<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\Crab\MobileData;
use App\Services\Crab\Sync\SyncService;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Data & transaksi aplikasi lapangan (LLD §5.2). Semua dibatasi tambak dari token (ApiContext).
 *
 *   GET  /api/mobile/crab/legal-context   tambak & gudang pengguna
 *   POST /api/mobile/crab/device          registrasi perangkat + token FCM
 *   GET  /api/mobile/crab/bootstrap       snapshot offline + sync_cursor
 *   GET  /api/mobile/crab/changes?since=  delta sejak cursor
 *   GET  /api/mobile/crab/apartment/{code} detail box hasil pindai
 *   POST /api/mobile/crab/{jenis}         satu transaksi (stocking, feeding, …): body = satu item offline-sync tanpa endpoint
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

    public function bootstrap(): ResponseInterface
    {
        return $this->run(fn () => (new MobileData($this->user()))->snapshot());
    }

    public function changes(): ResponseInterface
    {
        $since = (string) $this->request->getGet('since');
        $d     = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $since);
        if ($d === false || $d->format('Y-m-d H:i:s') !== $since) {
            return $this->fail(422, 'VALIDATION', 'Parameter since wajib berformat YYYY-MM-DD HH:MM:SS (sync_cursor terakhir).');
        }

        return $this->run(fn () => (new MobileData($this->user()))->snapshot($since));
    }

    /** GET tasks?date=Y-m-d: tugas tambak tanggal itu + sub-tugas; rak tugas saya (is_mine) di atas. */
    public function tasks(): ResponseInterface
    {
        $date = (string) $this->request->getGet('date');
        $d    = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($d === false || $d->format('Y-m-d') !== $date) {
            return $this->fail(422, 'VALIDATION', 'Parameter date wajib berformat YYYY-MM-DD.');
        }
        return $this->run(function () use ($date): array {
            $this->can('m.tugas', 'R');

            return ['tasks' => (new MobileData($this->user()))->tasks($date, $date)];
        });
    }

    /** GET history?page=1&per_page=50 (maks 200): status entri yang pernah dikirim user ini. */
    public function history(): ResponseInterface
    {
        $int  = fn (string $k, int $def): int => ctype_digit((string) $this->request->getGet($k)) ? max(1, (int) $this->request->getGet($k)) : $def;

        return $this->run(fn () => (new MobileData($this->user()))->history($int('page', 1), min(200, $int('per_page', 50))));
    }

    public function apartment(string $code): ResponseInterface
    {
        return $this->run(fn () => (new MobileData($this->user()))->apartment(rawurldecode($code)));
    }

    /**
     * Endpoint transaksi tunggal: jalur yang sama dengan offline-sync (satu item).
     * POSTED/DUPLICATE 200; CONFLICT 409 (tersimpan untuk ditinjau); RETRY_LATER 409; FAILED = status aturan yang menolak.
     */
    public function transaction(string ...$segments): ResponseInterface // router memecah 'evidence/meta' jadi dua argumen
    {
        $item = ['endpoint' => '/api/mobile/crab/' . implode('/', $segments)] + $this->body();
        $r    = (new SyncService($this->user()))->process([$item], $this->request->getHeaderLine('X-Device-Time') ?: null)['results'][0];
        $data = ['client_reference_id' => $r['client_reference_id'], 'sync_status' => $r['sync_status'], 'target_id' => $r['target_id']];

        return in_array($r['sync_status'], ['POSTED', 'DUPLICATE'], true)
            ? $this->ok($data, $r['sync_status'] === 'POSTED' ? 'Tersimpan.' : 'Sudah tersimpan sebelumnya.')
            : $this->fail($r['http'], $r['error_code'] ?? $r['sync_status'], $r['message'] ?? '', $data);
    }
}
