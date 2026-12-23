<?php

namespace App\Services\Auth;

use RuntimeException;

/**
 * Google ID token tidak lolos verifikasi.
 */
class GoogleIdTokenException extends RuntimeException {}
