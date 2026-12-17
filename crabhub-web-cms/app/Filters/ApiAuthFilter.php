<?php

declare(strict_types=1);

namespace App\Filters;

use App\Libraries\ApiContext;
use App\Services\ApiToken;
use App\Services\UserAuth;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

/**
 * Filter API mobile (LLD §5.1, §5.4, §8):
 *   1. build di bawah versi minimum → 426 APP_UPDATE_REQUIRED (kecuali argumen 'noversion', untuk app-version/check);
 *   2. Bearer token → akun aktif + peran + tambak (dibaca ulang tiap request) → ApiContext, kecuali argumen 'public' (login).
 * Akun yang tidak lagi boleh masuk: token dicabut, 401 TOKEN_INVALID.
 */
class ApiAuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $arguments = (array) $arguments;
        ApiContext::set(null);

        if (! in_array('noversion', $arguments, true) && self::updateRequired($request->getHeaderLine('X-App-Build'))) {
            return self::fail(426, 'APP_UPDATE_REQUIRED', 'Versi aplikasi sudah tidak didukung. Perbarui aplikasi; data yang belum terkirim tetap aman.');
        }
        if (in_array('public', $arguments, true) || in_array('noversion', $arguments, true)) {
            return null;
        }

        $header = $request->getHeaderLine('Authorization');
        $tokens = new ApiToken();
        $token  = str_starts_with($header, 'Bearer ') ? $tokens->resolve(substr($header, 7)) : null;
        $user   = $token === null ? null : (new UserAuth())->sessionUser($token['user_id']);
        if ($user === null) {
            if ($token !== null) {
                $tokens->revoke($token['token_id']);
            }

            return self::fail(401, 'TOKEN_INVALID', 'Sesi berakhir. Silakan masuk lagi.');
        }
        ApiContext::set($user + ['device_id' => $token['device_id'], 'token_id' => $token['token_id']]);

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }

    /** Build kosong/tidak angka dianggap 0: klien wajib mengirim X-App-Build. Tanpa baris versi = tidak dicek. */
    public static function updateRequired(string $build): bool
    {
        $min = db_connect()->query("SELECT min_build_number FROM fnd_mobile_app_versions WHERE platform = 'ANDROID' AND enabled_flag")->getRow();

        return $min !== null && (ctype_digit($build) ? (int) $build : 0) < (int) $min->min_build_number;
    }

    private static function fail(int $status, string $code, string $message): ResponseInterface
    {
        return Services::response()->setStatusCode($status)->setJSON(['error_code' => $code, 'status' => 'error', 'message' => $message, 'data' => []]);
    }
}
