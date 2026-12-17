<?php

declare(strict_types=1);

namespace App\Libraries;

use LogicException;

/**
 * Konteks pengguna API untuk request ini (apiContext() LLD §5.1), diisi ApiAuthFilter dari token:
 * bentuk UserAuth::sessionUser() + device_id + token_id. Semua query service memakai company_id/site_id dari sini.
 */
final class ApiContext
{
    private static ?array $user = null;

    public static function set(?array $user): void
    {
        self::$user = $user;
    }

    public static function user(): array
    {
        return self::$user ?? throw new LogicException('ApiContext kosong: rute API tanpa filter api.');
    }
}
