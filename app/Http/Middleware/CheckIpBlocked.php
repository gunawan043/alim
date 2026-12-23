<?php

namespace App\Http\Middleware;

use App\Models\FailedLoginAttempt;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menolak percobaan masuk dari IP yang sedang diblokir.
 *
 * - Tanpa parameter (grup web global): hanya memeriksa halaman `login`.
 * - `ip.blocked:api` (route auth API mobile): selalu memeriksa dan menjawab
 *   JSON 429, supaya blokir IP dari Super Admin juga berlaku di aplikasi.
 */
class CheckIpBlocked
{
    public function handle(Request $request, Closure $next, ?string $mode = null): Response
    {
        if ($mode === 'api') {
            return $this->handleApi($request, $next);
        }

        if ($request->path() !== 'login') {
            return $next($request);
        }

        // User is already on the login page — let them see the countdown, don't re-redirect
        if ($request->hasSession() && $request->session()->has('lockout')) {
            return $next($request);
        }

        $block = $this->activeBlock($request);

        // IP diblokir sementara setelah mencapai batas percobaan login.
        if ($block) {
            $seconds = now()->diffInSeconds($block->locked_until, false);

            return redirect()
                ->route('login')
                ->withErrors(['ip_blocked' => "IP diblokir sementara. Silakan coba lagi setelah {$block->locked_until->diffForHumans()}."])
                ->with(['lockout' => true, 'seconds' => (int) $seconds]);
        }

        return $next($request);
    }

    private function handleApi(Request $request, Closure $next): Response
    {
        $block = $this->activeBlock($request);

        if (! $block) {
            return $next($request);
        }

        $seconds = max(1, (int) ceil(now()->diffInSeconds($block->locked_until, false)));

        return response()->json([
            'success' => false,
            'message' => 'Akses masuk dari jaringan ini diblokir sementara. Silakan coba lagi nanti.',
            'error' => [
                'code' => 'IP_BLOCKED',
                'message' => 'Akses masuk dari jaringan ini diblokir sementara. Silakan coba lagi nanti.',
                'retry_after' => $seconds,
            ],
        ], 429, ['Retry-After' => (string) $seconds]);
    }

    private function activeBlock(Request $request): ?FailedLoginAttempt
    {
        $ip = $request->ip();

        if (! $ip) {
            return null;
        }

        $block = FailedLoginAttempt::forIp($ip)->active()->first();

        return $block && $block->isLockedByIp() ? $block : null;
    }
}
