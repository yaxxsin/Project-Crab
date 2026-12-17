<?php

namespace App\Services\Crab;

/**
 * Batch (F-13, F-15): buat rencana (DRAFT) → mulai (ACTIVE) memakai semua box aktif tambak, dan pindah kepiting ke/dari
 * rak karantina (F-18). Satu tambak hanya punya satu batch berjalan, jadi satu box hanya di satu batch aktif.
 */
final class BatchService extends TenantService
{
    public function create(string $name, int $days, ?float $seedUnitCost = null): array
    {
        return $this->tx(function () use ($name, $days, $seedUnitCost): array {
            $boxes = (int) $this->db->query('SELECT count(*) AS n FROM crab_apartments WHERE company_id = ? AND site_id = ? AND enabled_flag', [$this->user['company_id'], $this->user['site_id']])->getRow()->n;
            $row   = ['batch_num' => (new DocSequenceService($this->db))->next($this->user['company_id'], 'CRB'), 'batch_name' => $name,
                'warehouse_id'    => $this->warehouse(), 'apartment_target' => max(1, $boxes), 'duration_days' => $days,
                'seed_unit_cost'  => $seedUnitCost];
            $this->db->table('crab_batch_headers_all')->insert($this->row($row));
            $this->audit('crab_batch_headers_all', $this->db->insertID(), 'INSERT', null, $row);

            return ['batch' => $row['batch_num']];
        });
    }

    /**
     * F-15: ubah durasi, jam pakan, hari cek air, harga bibit per ekor selama batch belum ditutup. Siklus yang sudah ditebar
     * tidak diubah; tugas mulai besok yang belum disentuh dibuat ulang dengan jadwal baru.
     */
    public function schedule(string $batchNum, int $days, ?string $feedTime, ?int $waterWeekday, ?float $seedUnitCost): array
    {
        return $this->tx(function () use ($batchNum, $days, $feedTime, $waterWeekday, $seedUnitCost): array {
            $b = $this->db->query(
                'SELECT * FROM crab_batch_headers_all WHERE company_id = ? AND site_id = ? AND batch_num = ? FOR UPDATE',
                [$this->user['company_id'], $this->user['site_id'], $batchNum],
            )->getRowArray() ?? throw new RuleException('BATCH_NOT_FOUND', "Batch {$batchNum} tidak ditemukan.", 404);
            if (in_array($b['document_status'], ['CLOSED', 'CANCELLED'], true)) {
                throw new RuleException('BATCH_CLOSED', "Batch {$batchNum} sudah ditutup.");
            }
            $new = ['duration_days' => $days, 'feed_time' => $feedTime, 'water_check_weekday' => $waterWeekday, 'seed_unit_cost' => $seedUnitCost];
            $this->db->table('crab_batch_headers_all')->where('batch_header_id', $b['batch_header_id'])->update($this->touch($new));
            $this->audit('crab_batch_headers_all', $b['batch_header_id'], 'UPDATE', array_intersect_key($b, $new), $new);

            $tomorrow = date('Y-m-d', strtotime('+1 day'));
            $dates    = array_column($this->db->query(
                "DELETE FROM crab_task_headers h WHERE h.batch_header_id = ? AND h.due_date >= ? AND h.task_status = 'PENDING'
                   AND NOT EXISTS (SELECT 1 FROM crab_task_lines l WHERE l.task_header_id = h.task_header_id AND l.done_at IS NOT NULL)
                 RETURNING h.due_date::text AS d",
                [$b['batch_header_id'], $tomorrow],
            )->getResultArray(), 'd');
            $tasks = new TaskService($this->user, $this->db);
            foreach (array_unique($dates) as $d) {
                $tasks->generate($d);
            }

            return ['batch' => $batchNum];
        });
    }

    /** Ditolak bila ada batch berjalan atau box karantina kurang; membuat gudang virtual batch (pakan terpakai, plan mobile). */
    public function start(string $batchNum): array
    {
        return $this->tx(function () use ($batchNum): array {
            $b = $this->db->query(
                'SELECT * FROM crab_batch_headers_all WHERE company_id = ? AND site_id = ? AND batch_num = ? FOR UPDATE',
                [$this->user['company_id'], $this->user['site_id'], $batchNum],
            )->getRowArray() ?? throw new RuleException('BATCH_NOT_FOUND', "Batch {$batchNum} tidak ditemukan.", 404);
            $this->lock();
            if ($b['document_status'] !== 'DRAFT') {
                throw new RuleException('BATCH_NOT_DRAFT', "Batch {$batchNum} sudah dimulai atau selesai.");
            }
            try {
                $active = $this->activeBatch();
            } catch (RuleException) {
                $active = null;
            }
            if ($active !== null) {
                throw new RuleException('BATCH_ACTIVE_EXISTS', "Batch {$active['batch_num']} masih berjalan. Selesaikan dulu sebelum memulai batch baru.");
            }
            $c = $this->db->query(
                'SELECT count(*) AS total, count(*) FILTER (WHERE r.is_quarantine) AS q FROM crab_apartments a JOIN crab_racks r ON r.rack_id = a.rack_id
                 WHERE a.company_id = ? AND a.site_id = ? AND a.enabled_flag',
                [$this->user['company_id'], $this->user['site_id']],
            )->getRow();
            if ((int) $c->total === 0) {
                throw new RuleException('NO_BOXES', 'Belum ada box. Buat rak & box di Budidaya › Rak & box dulu.');
            }
            $need = $this->quarantineNeed((int) $c->total);
            if ((int) $c->q < $need) {
                throw new RuleException('QUARANTINE_RATIO', "Box karantina {$c->q} dari {$c->total} (minimal {$need}). Tambah box di rak karantina dulu.");
            }

            $vwh = 'VB-' . substr($batchNum, 4); // CRB/26000003 → VB-26000003
            $this->db->table('hr_organization_io')->insert($this->row(['warehouse_id' => $vwh, 'warehouse_name' => "Gudang virtual {$batchNum}", 'is_virtual_warehouse' => true]));
            $this->db->query(
                'INSERT INTO crab_batch_apartments (batch_header_id, apartment_id, created_by, last_updated_by)
                 SELECT ?, apartment_id, ?, ? FROM crab_apartments WHERE company_id = ? AND site_id = ? AND enabled_flag',
                [$b['batch_header_id'], $this->user['user_id'], $this->user['user_id'], $this->user['company_id'], $this->user['site_id']],
            );
            $new = ['document_status' => 'ACTIVE', 'start_date' => date('Y-m-d'), 'virtual_warehouse_id' => $vwh, 'apartment_count' => (int) $c->total,
                'posted_by'           => $this->user['user_id'], 'posted_date' => date('Y-m-d H:i:s')];
            $this->db->table('crab_batch_headers_all')->where('batch_header_id', $b['batch_header_id'])->update($this->touch($new));
            $this->audit('crab_batch_headers_all', $b['batch_header_id'], 'UPDATE', ['document_status' => 'DRAFT'], $new);

            return ['batch' => $batchNum, 'boxes' => (int) $c->total];
        });
    }

    /** Kepiting di box produksi → box kosong pertama di rak karantina, atau sebaliknya. */
    public function moveQuarantine(string $code): array
    {
        return $this->tx(function () use ($code): array {
            $from = $this->apartment($code);
            if ($from['cycle'] === null) {
                throw new RuleException('APARTMENT_EMPTY', "{$from['apartment_code']} kosong; tidak ada kepiting untuk dipindah.");
            }
            $toQuarantine = $from['is_quarantine'] !== 't';
            $to           = $this->db->query(
                "SELECT a.apartment_id, a.apartment_code FROM crab_apartments a JOIN crab_racks r ON r.rack_id = a.rack_id
                 WHERE a.company_id = ? AND a.site_id = ? AND a.enabled_flag AND r.enabled_flag AND r.is_quarantine = ?
                   AND NOT EXISTS (SELECT 1 FROM crab_cycles c WHERE c.apartment_id = a.apartment_id AND c.cycle_status IN ('GROWING', 'READY_HARVEST'))
                 ORDER BY r.sort_order, a.apartment_code LIMIT 1 FOR UPDATE OF a SKIP LOCKED",
                [$this->user['company_id'], $this->user['site_id'], $toQuarantine],
            )->getRowArray() ?? throw new RuleException('NO_EMPTY_BOX', $toQuarantine ? 'Rak karantina penuh: tidak ada box kosong.' : 'Tidak ada box produksi yang kosong.');

            $cycle = $from['cycle'];
            $this->db->table('crab_apartment_transfers')->insert($this->row([
                'cycle_id' => $cycle['cycle_id'], 'from_apartment_id' => $from['apartment_id'], 'to_apartment_id' => $to['apartment_id'],
                'reason'   => $toQuarantine ? 'Pindah ke karantina' : 'Kembali dari karantina', 'cycle_client_ref' => $cycle['client_reference_id'],
                'captured_at' => date('Y-m-d H:i:s'),
            ]));
            $this->audit('crab_apartment_transfers', $this->db->insertID(), 'INSERT', null, ['from' => $from['apartment_code'], 'to' => $to['apartment_code']]);
            $this->db->table('crab_cycles')->where('cycle_id', $cycle['cycle_id'])->update($this->touch(['apartment_id' => $to['apartment_id']]));
            $this->db->table('crab_apartments')->where('apartment_id', $from['apartment_id'])->update($this->touch(['apartment_status' => 'EMPTY']));
            $this->db->table('crab_apartments')->where('apartment_id', $to['apartment_id'])->update($this->touch(['apartment_status' => $toQuarantine ? 'QUARANTINE' : 'OCCUPIED']));

            return ['from' => $from['apartment_code'], 'to' => $to['apartment_code']];
        });
    }
}
