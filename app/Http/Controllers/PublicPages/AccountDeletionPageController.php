<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicPages;

use App\Http\Controllers\Controller;
use App\Mail\AccountDeletionLinkMail;
use App\Models\AccountDeletionRequest;
use App\Models\User;
use App\Services\AccountDeletionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

/**
 * Halaman web hapus akun (/hapus-akun) untuk wali yang tidak bisa masuk ke
 * aplikasi — tautan ini dicantumkan di Google Play.
 *
 *   1. Wali mengisi email akun → tautan konfirmasi bertanda tangan dikirim ke
 *      email itu (respons selalu sama agar email terdaftar tidak bisa ditebak).
 *   2. Wali membuka tautan → halaman konfirmasi → tombol "Hapus akun saya".
 *      Konfirmasi lewat POST agar pemindai tautan di kotak masuk tidak
 *      menghapus akun secara tidak sengaja.
 */
class AccountDeletionPageController extends Controller
{
    private const LINK_TTL_MINUTES = 60;

    public function __construct(private readonly AccountDeletionService $deletions) {}

    public function show(): View
    {
        return view('public.hapus-akun.form', ['graceDays' => AccountDeletionService::GRACE_DAYS]);
    }

    public function send(Request $request): RedirectResponse
    {
        // Honeypot: bot biasanya mengisi semua kolom.
        if (filled($request->input('website'))) {
            return redirect()->route('public.hapus-akun.index')->with('status', 'sent');
        }

        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ], [
            'email.required' => 'Email akun wajib diisi.',
            'email.email' => 'Format email tidak valid.',
        ]);

        $user = User::query()->where('email', $data['email'])->first();

        if ($user !== null && $user->is_active && $this->isWali($user)) {
            $link = URL::temporarySignedRoute(
                'public.hapus-akun.confirm',
                now()->addMinutes(self::LINK_TTL_MINUTES),
                ['user' => $user->getKey()],
            );

            try {
                Mail::to($user->email)->send(new AccountDeletionLinkMail($user->name, $link, self::LINK_TTL_MINUTES));
            } catch (\Throwable $e) {
                Log::warning('Email tautan hapus akun gagal dikirim', ['user_id' => $user->getKey(), 'error' => $e->getMessage()]);
            }
        }

        return redirect()->route('public.hapus-akun.index')->with('status', 'sent');
    }

    public function confirm(Request $request, string $user): View
    {
        $account = User::query()->find($user);

        return view('public.hapus-akun.confirm', [
            'account' => $account !== null && $account->is_active ? $account : null,
            'graceDays' => AccountDeletionService::GRACE_DAYS,
        ]);
    }

    public function destroy(Request $request, string $user): View
    {
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:300'],
        ]);

        $account = User::query()->find($user);

        if ($account !== null && $account->is_active) {
            $this->deletions->request(
                user: $account,
                source: AccountDeletionRequest::SOURCE_WEB,
                reason: $data['reason'] ?? null,
                ip: $request->ip(),
                userAgent: $request->userAgent(),
            );
        }

        return view('public.hapus-akun.done', ['graceDays' => AccountDeletionService::GRACE_DAYS]);
    }

    private function isWali(User $user): bool
    {
        return (bool) $user->is_wali || $user->activeWaliSantri()->exists();
    }
}
