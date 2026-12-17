<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Filters\ApiAuthFilter;
use App\Libraries\MenuAccess;
use App\Services\ApiToken;
use App\Services\Crab\RuleException;
use App\Services\UserAuth;
use CodeIgniter\HTTP\ResponseInterface;
use DomainException;

/**
 * Masuk/keluar aplikasi lapangan & cek versi (LLD §5.2).
 *
 *   POST /api/mobile/crab/login              {email, password, device_id} → token perangkat
 *   POST /api/mobile/crab/logout             cabut token perangkat ini
 *   GET|POST /api/mobile/crab/app-version/check
 */
class CrabAuth extends ApiController
{
    /** Kode UserAuth → status HTTP. Pesan tetap generik untuk sandi salah / email tak dikenal. */
    private const LOGIN_ERRORS = [
        'INVALID_CREDENTIALS' => [401, 'Email atau kata sandi salah.'],
        'ACCOUNT_LOCKED'      => [429, 'Terlalu banyak percobaan. Coba lagi dalam 15 menit.'],
        'ACCOUNT_DISABLED'    => [403, 'Akun dinonaktifkan. Hubungi pemilik tambak.'],
        'NO_ACCESS'           => [403, 'Akun belum terhubung ke tambak.'],
    ];

    public function login(): ResponseInterface
    {
        $b      = $this->body();
        $device = trim((string) ($b['device_id'] ?? $this->request->getHeaderLine('X-Device-Id')));
        if (! is_string($b['email'] ?? null) || ! is_string($b['password'] ?? null) || $device === '' || strlen($device) > 100) {
            return $this->fail(422, 'VALIDATION', 'Email, kata sandi, dan id perangkat wajib diisi.');
        }

        try {
            $user = (new UserAuth())->attempt($b['email'], $b['password']);
        } catch (DomainException $e) {
            [$status, $message] = self::LOGIN_ERRORS[$e->getMessage()] ?? [401, 'Email atau kata sandi salah.'];

            return $this->fail($status, $e->getMessage(), $message);
        }
        if (! str_contains(MenuAccess::rights($user['role'])['m.tugas'] ?? '', 'R')) {
            return $this->fail(403, 'NO_MOBILE_ACCESS', 'Akun ini tidak punya akses aplikasi lapangan.');
        }

        return $this->ok([
            'token'      => (new ApiToken())->issue($user['user_id'], $device),
            'expires_at' => date('Y-m-d H:i:s', strtotime('+' . ApiToken::TTL_DAYS . ' days')),
            'user'       => ['user_id' => $user['user_id'], 'name' => $user['name'], 'role' => $user['role'], 'farm' => $user['farm']],
        ], 'Berhasil masuk.');
    }

    public function logout(): ResponseInterface
    {
        (new ApiToken())->revoke($this->user()['token_id']);

        return $this->ok([], 'Berhasil keluar.');
    }

    public function appVersion(): ResponseInterface
    {
        $build = $this->request->getHeaderLine('X-App-Build');
        $v     = db_connect()->query("SELECT min_build_number, latest_build_number, latest_version_name, download_url
            FROM fnd_mobile_app_versions WHERE platform = 'ANDROID' AND enabled_flag")->getRowArray();
        $required = ApiAuthFilter::updateRequired($build);
        db_connect()->table('fnd_mobile_app_version_check_logs')->insert([
            'device_id' => substr($this->request->getHeaderLine('X-Device-Id'), 0, 100) ?: null, 'platform' => 'ANDROID',
            'build_number' => ctype_digit($build) ? (int) $build : null, 'update_required' => $required,
        ]);

        return $this->ok([
            'min_build'      => (int) ($v['min_build_number'] ?? 0),
            'latest_build'   => (int) ($v['latest_build_number'] ?? 0),
            'latest_version' => $v['latest_version_name'] ?? null,
            'download_url'   => $v['download_url'] ?? null,
            'update_required' => $required,
        ]);
    }
}
