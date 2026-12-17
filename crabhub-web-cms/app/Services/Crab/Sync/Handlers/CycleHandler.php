<?php

declare(strict_types=1);

namespace App\Services\Crab\Sync\Handlers;

use App\Services\Crab\RuleException;
use App\Services\Crab\Sync\RetryLater;

/**
 * Dasar handler entri per kepiting (bobot, mortalitas, karantina, panen): siklus dari cycle_client_ref (tebar offline)
 * atau apartment_code, dan aturan batch ditutup (spec §5.8).
 */
abstract class CycleHandler extends BaseHandler
{
    /** @return array{0: array, 1: array} [siklus hidup + apartment_code, batch] */
    protected function resolveCycle(array $p): array
    {
        $t = [$this->user['company_id'], $this->user['site_id']];
        if (($p['cycle_client_ref'] ?? null) !== null) {
            $ref = self::str($p, 'cycle_client_ref', 64);
            $c   = $this->db->query(
                'SELECT c.*, a.apartment_code FROM crab_cycles c JOIN crab_apartments a USING (apartment_id)
                 WHERE c.client_reference_id = ? AND c.company_id = ? AND c.site_id = ? FOR UPDATE OF c',
                [$ref, ...$t],
            )->getRowArray();
            if ($c === null) {
                $log = $this->db->query('SELECT sync_status, resolution FROM crab_sync_logs WHERE client_reference_id = ? AND company_id = ?', [$ref, $t[0]])->getRowArray();
                if (($log['resolution'] ?? null) === 'REJECTED') {
                    throw new RuleException('PARENT_REJECTED', 'Tebar yang dirujuk ditolak pemilik.', 422);
                }
                if (($log['sync_status'] ?? null) === 'FAILED') {
                    throw new RuleException('PARENT_FAILED', 'Tebar yang dirujuk gagal disimpan.', 422);
                }

                throw new RetryLater("Tebar {$ref} belum diterima server.");
            }
        } else {
            $code = strtoupper(self::str($p, 'apartment_code', 30));
            $a    = $this->db->query(
                'SELECT apartment_id, apartment_code FROM crab_apartments WHERE company_id = ? AND site_id = ? AND apartment_code = ? AND enabled_flag',
                [...$t, $code],
            )->getRowArray() ?? throw new RuleException('APARTMENT_NOT_FOUND', "Apartemen {$code} tidak ditemukan.", 404);
            $c = $this->db->query(
                "SELECT c.*, ? AS apartment_code FROM crab_cycles c WHERE c.apartment_id = ? AND c.cycle_status IN ('GROWING', 'READY_HARVEST') FOR UPDATE",
                [$a['apartment_code'], $a['apartment_id']],
            )->getRowArray() ?? throw new RuleException('APARTMENT_EMPTY', "Box {$a['apartment_code']} kosong; belum ada kepiting.");
        }
        if (! in_array($c['cycle_status'], ['GROWING', 'READY_HARVEST'], true)) {
            throw new RuleException('CYCLE_ENDED', "Kepiting box {$c['apartment_code']} sudah dipanen atau mati.", 422);
        }

        return [$c, $this->db->query('SELECT * FROM crab_batch_headers_all WHERE batch_header_id = ?', [$c['batch_header_id']])->getRowArray()];
    }

    /**
     * Batch ditutup: entri dengan tanggal ≤ close_date → LATE (atau CONFLICT bila memindah stok/populasi); sesudahnya FAILED.
     *
     * @return string sync_flag untuk baris tujuan
     */
    protected static function closedFlag(array $batch, string $capturedAt, bool $movesStock, string $flag): string
    {
        if (! in_array($batch['document_status'], ['CLOSED', 'CANCELLED'], true)) {
            return $flag;
        }
        if ($batch['close_date'] !== null && substr($capturedAt, 0, 10) <= $batch['close_date']) {
            return $movesStock ? throw new RuleException('BATCH_CLOSED', "Batch {$batch['batch_num']} sudah ditutup; entri menunggu ditinjau pemilik.") : 'LATE';
        }

        throw new RuleException('BATCH_CLOSED', "Batch {$batch['batch_num']} sudah ditutup.", 422);
    }
}
