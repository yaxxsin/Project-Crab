<?php

declare(strict_types=1);

namespace App\Services\Crab;

use App\Services\Crab\Sync\Handlers\FeedingHandler;
use App\Services\Crab\Sync\SyncItem;
use App\Services\Crab\Sync\SyncService;

/**
 * Catatan › Tinjau (LLD §6.6): owner/manajer memutuskan entri HP berstatus CONFLICT.
 *   ACCEPT  jalankan ulang handler yang sama atas nama pekerja (aturan bisnis tetap berlaku; masih bentrok → error, log tetap terbuka).
 *           FEEDING_DUPLICATE: pakan lama dibalik, pakan baru diposting.
 *   MERGE   hanya FEEDING_DUPLICATE: pakan lama dibalik, diposting ulang dengan qty lama + baru.
 *   REJECT  alasan wajib; HP yang mengirim ulang mendapat FAILED REJECTED.
 */
final class ConflictService extends TenantService
{
    public const ACTIONS = ['ACCEPT', 'MERGE', 'REJECT'];

    /** @return array{id: int, resolution: string, target_id: ?int} */
    public function resolve(int $syncLogId, string $action, string $note): array
    {
        return $this->tx(function () use ($syncLogId, $action, $note): array {
            $log = $this->db->query(
                "SELECT * FROM crab_sync_logs WHERE sync_log_id = ? AND company_id = ? AND site_id = ? AND sync_status = 'CONFLICT' FOR UPDATE",
                [$syncLogId, $this->user['company_id'], $this->user['site_id']],
            )->getRowArray() ?? throw new RuleException('CONFLICT_NOT_FOUND', 'Entri yang perlu ditinjau tidak ditemukan.', 404);
            if ($log['resolution'] !== null) {
                throw new RuleException('ALREADY_RESOLVED', 'Entri ini sudah diputuskan.');
            }
            $note = trim($note);
            if ($action === 'REJECT' && mb_strlen($note) < 5) {
                throw new RuleException('VALIDATION', 'Alasan penolakan minimal 5 karakter.', 422, ['note' => 'Alasan minimal 5 karakter.']);
            }
            if ($action === 'MERGE' && $log['error_code'] !== 'FEEDING_DUPLICATE') {
                throw new RuleException('MERGE_NOT_ALLOWED', 'Gabung hanya untuk pakan ganda di rak & tanggal yang sama.', 422);
            }

            $target = null;
            $table  = null;
            if ($action !== 'REJECT') {
                $kind    = SyncService::kind($log['endpoint']);
                $handler = SyncService::HANDLERS[$kind] ?? throw new RuleException('UNKNOWN_ENDPOINT', 'Jenis entri tidak dikenal.', 422);
                $worker  = ['user_id' => $log['user_id'], 'company_id' => $log['company_id'], 'site_id' => $log['site_id'], 'device_id' => $log['device_id']];
                $item    = new SyncItem($log['client_reference_id'], $kind, (int) $log['schema_version'], $log['captured_at'], json_decode($log['payload'], true) ?? [], 'CONFLICT');
                $target  = $log['error_code'] === 'FEEDING_DUPLICATE'
                    ? (new FeedingHandler($worker, $this->db))->replace($item, $action === 'MERGE')
                    : (new $handler($worker, $this->db))->handle($item);
                $table = $handler::TARGET;
            }
            $new = [
                'resolution' => ['ACCEPT' => 'ACCEPTED', 'MERGE' => 'MERGED', 'REJECT' => 'REJECTED'][$action],
                'resolved_by' => $this->user['user_id'], 'resolved_at' => date('Y-m-d H:i:s'), 'resolution_note' => $note === '' ? null : mb_substr($note, 0, 500),
                'target_id' => $target, 'target_table' => $table,
            ];
            $this->db->table('crab_sync_logs')->where('sync_log_id', $syncLogId)->update($this->touch($new));
            $this->audit('crab_sync_logs', $syncLogId, 'RESOLVE', ['resolution' => null], $new);

            return ['id' => $syncLogId, 'resolution' => $new['resolution'], 'target_id' => $target];
        });
    }
}
