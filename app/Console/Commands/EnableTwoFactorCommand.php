<?php

namespace App\Console\Commands;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Aktifkan kebijakan 2FA secara aman.
 *
 * Command ini menolak mengaktifkan 2FA bila masih ada Super Admin aktif yang
 * belum memasang authenticator. Dengan begitu admin tidak terkunci saat email
 * atau WhatsApp sedang bermasalah.
 */
class EnableTwoFactorCommand extends Command
{
    protected $signature = 'security:enable-2fa
                            {--scope=super_admin : all atau super_admin}
                            {--force : Tetap aktifkan walau ada admin belum memasang TOTP}';

    protected $description = 'Aktifkan 2FA setelah admin memasang authenticator (TOTP)';

    public function handle(): int
    {
        $scope = (string) $this->option('scope');

        if (! in_array($scope, ['all', 'super_admin'], true)) {
            $this->error('Scope harus "all" atau "super_admin".');

            return self::FAILURE;
        }

        $admins = User::query()
            ->where('is_active', true)
            ->where(function ($query) {
                $query->where('is_system_admin', true)
                    ->orWhereHas('roles', fn ($roles) => $roles->where('name', 'Super Admin'));
            })
            ->get();

        if ($admins->isEmpty()) {
            $this->error('Tidak ada Super Admin aktif yang ditemukan.');

            return self::FAILURE;
        }

        $withoutTotp = $admins->reject(fn (User $user) => $user->hasTotpEnabled());

        if ($withoutTotp->isNotEmpty()) {
            $this->warn('Super Admin berikut belum memasang authenticator:');
            $this->line('  - '.$withoutTotp->map(fn (User $user) => $user->email)->implode(', '));

            if (! $this->option('force')) {
                $this->newLine();
                $this->error('2FA belum diaktifkan. Pasang authenticator terlebih dahulu di Profil → Keamanan Akun.');
                $this->line('Setelah semua admin memasang TOTP, jalankan ulang: php artisan security:enable-2fa --scope='.$scope);

                return self::FAILURE;
            }

            $this->warn('--force dipakai; admin tanpa TOTP tetap bisa memakai email/WhatsApp.');
        }

        SystemSetting::set('security_2fa_enabled', '1', 'security');
        SystemSetting::set('security_2fa_scope', $scope, 'security');
        Cache::forget('system_settings_map');

        $this->info('2FA diaktifkan dengan scope: '.$scope);
        $this->line('Pengguna dengan authenticator langsung memakai TOTP saat login.');
        $this->line('Pengguna lain memakai OTP email/WhatsApp sesuai kebijakan.');

        return self::SUCCESS;
    }
}
