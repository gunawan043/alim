<?php

namespace App\Support;

/**
 * Password sementara acak untuk akun yang dibuat petugas (mis. operator
 * santri). Tidak pernah diturunkan dari data yang diketahui orang lain
 * seperti NIS/NISN. Huruf/angka yang mirip (0/O, 1/l/I) dihilangkan agar
 * mudah didiktekan.
 */
final class TemporaryPassword
{
    private const ALPHABET = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';

    private const LENGTH = 10;

    public static function generate(): string
    {
        $alphabet = self::ALPHABET;
        $max = strlen($alphabet) - 1;

        do {
            $password = '';
            for ($i = 0; $i < self::LENGTH; $i++) {
                $password .= $alphabet[random_int(0, $max)];
            }
        } while (! preg_match('/[a-z]/', $password) || ! preg_match('/[A-Z]/', $password) || ! preg_match('/\d/', $password));

        return $password;
    }
}
