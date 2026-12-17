<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\Crab\Sync\SyncService;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * POST /api/mobile/crab/offline-sync {device_id, app_build, transactions[≤50]} (LLD §6.2).
 * Selalu 200 dengan hasil per item; HP menandai tiap entri menurut sync_status.
 */
class CrabSync extends ApiController
{
    public function batch(): ResponseInterface
    {
        $tx = $this->body()['transactions'] ?? null;
        if (! is_array($tx) || ! array_is_list($tx)) {
            return $this->fail(422, 'VALIDATION', 'transactions wajib berupa daftar.');
        }
        if (count($tx) > SyncService::MAX_ITEMS) {
            return $this->fail(422, 'BATCH_TOO_LARGE', 'Maksimal ' . SyncService::MAX_ITEMS . ' transaksi per kiriman.');
        }
        $out            = (new SyncService($this->user()))->process($tx, $this->request->getHeaderLine('X-Device-Time') ?: null);
        $out['results'] = array_map(static function (array $r): array {
            unset($r['http']);

            return $r;
        }, $out['results']);

        return $this->ok($out);
    }
}
