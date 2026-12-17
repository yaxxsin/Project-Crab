<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use CodeIgniter\HTTP\ResponseInterface;

/**
 * Data & transaksi aplikasi lapangan (LLD §5.2). Semua dibatasi tambak dari token (ApiContext).
 *
 *   GET  /api/mobile/crab/legal-context   tambak & gudang pengguna
 *   POST /api/mobile/crab/device          registrasi perangkat + token FCM
 */
class CrabMobile extends ApiController
{
    public function legalContext(): ResponseInterface
    {
        $u = $this->user();

        return $this->ok(db_connect()->query(
            "SELECT ou.company_id, ou.site_id, ou.site_name, ou.timezone,
                    (SELECT io.warehouse_id FROM fnd_user_io io JOIN hr_organization_io w USING (company_id, warehouse_id)
                     WHERE io.user_id = ? AND io.company_id = ou.company_id AND w.site_id = ou.site_id AND io.enabled_flag
                     ORDER BY io.id LIMIT 1) AS warehouse_id
             FROM hr_organization_units ou WHERE ou.company_id = ? AND ou.site_id = ?",
            [$u['user_id'], $u['company_id'], $u['site_id']],
        )->getRowArray());
    }

    public function device(): ResponseInterface
    {
        $u = $this->user();
        $b = $this->body();
        $s = static fn (string $k, int $max): ?string => is_scalar($b[$k] ?? null) && (string) $b[$k] !== '' ? substr((string) $b[$k], 0, $max) : null;
        $row = [
            'company_id' => $u['company_id'], 'site_id' => $u['site_id'], 'device_id' => $u['device_id'], 'user_id' => $u['user_id'],
            'platform' => $s('platform', 20), 'app_version' => $s('app_version', 30),
            'build_number' => is_numeric($b['build_number'] ?? null) ? (int) $b['build_number'] : null,
            'fcm_token' => $s('fcm_token', 500), 'created_by' => $u['user_id'], 'last_updated_by' => $u['user_id'],
        ];
        // Satu baris per perangkat; perangkat berganti pemakai (HP bersama) ikut berpindah.
        db_connect()->query(
            'INSERT INTO crab_device_registrations (company_id, site_id, device_id, user_id, platform, app_version, build_number, fcm_token, created_by, last_updated_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON CONFLICT (device_id) DO UPDATE SET company_id = EXCLUDED.company_id, site_id = EXCLUDED.site_id, user_id = EXCLUDED.user_id,
                platform = EXCLUDED.platform, app_version = EXCLUDED.app_version, build_number = EXCLUDED.build_number,
                fcm_token = EXCLUDED.fcm_token, last_updated_by = EXCLUDED.last_updated_by, last_update_date = CURRENT_TIMESTAMP',
            array_values($row),
        );

        return $this->ok(['device_id' => $u['device_id']], 'Perangkat terdaftar.');
    }
}
