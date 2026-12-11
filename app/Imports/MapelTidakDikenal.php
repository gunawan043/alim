<?php

namespace App\Imports;

/**
 * Mapel pada file impor SK tidak terdaftar di database.
 *
 * Dibedakan dari galat biasa karena barisnya sengaja dilewati — bukan
 * kegagalan yang perlu diperbaiki pengguna.
 */
class MapelTidakDikenal extends \RuntimeException
{
}
