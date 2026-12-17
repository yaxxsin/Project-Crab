<?php

declare(strict_types=1);

namespace App\Services\Crab;

/**
 * Data baca aplikasi lapangan (LLD §5.2, ERD §8): snapshot offline, delta sejak cursor, detail box.
 * Semua query dibatasi tambak pengguna token.
 */
final class MobileData extends TenantService
{
    /** Kolom boolean Postgres ('t'/'f') yang dikirim sebagai true/false. */
    private const BOOLS = ['enabled_flag', 'is_quarantine', 'requires_photo', 'evidence_pending', 'is_mine'];

    /**
     * Snapshot untuk offline (null) atau delta: baris dengan last_update_date >= $since − 1 detik, termasuk baris nonaktif
     * dan siklus yang sudah selesai. shortcut: cursor = jam DB; transaksi panjang yang commit setelah cursor dibaca bisa
     * terlewat bila lebih lama dari 1 detik tumpang tindih — naikkan tumpang tindih atau pakai xmin bila terjadi.
     */
    public function snapshot(?string $since = null): array
    {
        $cursor = $this->db->query("SELECT to_char(clock_timestamp(), 'YYYY-MM-DD HH24:MI:SS') AS c")->getRow()->c;
        $t      = [$this->user['company_id'], $this->user['site_id']];
        $delta  = $since !== null;
        $from   = $delta ? date('Y-m-d H:i:s', strtotime($since) - 1) : null;
        $cond   = static fn (string $alias): string => $delta ? " AND {$alias}.last_update_date >= ?" : '';
        $bind   = static fn (array $b) => $delta ? [...$b, $from] : $b;
        $live   = $delta ? '' : " AND b.document_status IN ('ACTIVE', 'HARVESTING')";

        $q = fn (string $sql, array $b): array => $this->cast($this->db->query($sql, $b)->getResultArray());

        $out = [
            'racks' => $q('SELECT r.rack_id, r.rack_code, r.rack_name, r.is_quarantine, r.sort_order, r.capacity, r.enabled_flag
                FROM crab_racks r WHERE r.company_id = ? AND r.site_id = ?' . $cond('r') . ' ORDER BY r.sort_order, r.rack_code', $bind($t)),
            'apartments' => $q('SELECT a.apartment_id, a.rack_id, a.apartment_code, a.apartment_number, a.apartment_status, a.enabled_flag
                FROM crab_apartments a WHERE a.company_id = ? AND a.site_id = ?' . $cond('a') . ' ORDER BY a.apartment_code', $bind($t)),
            'batches' => $q('SELECT b.batch_header_id, b.batch_num, b.batch_name, b.virtual_warehouse_id, b.duration_days, b.feed_time,
                    b.water_check_weekday, b.start_date, b.close_date, b.document_status
                FROM crab_batch_headers_all b WHERE b.company_id = ? AND b.site_id = ?' . $live . $cond('b') . ' ORDER BY b.start_date', $bind($t)),
            'batch_apartments' => $q('SELECT ba.batch_header_id, ba.apartment_id FROM crab_batch_apartments ba
                JOIN crab_batch_headers_all b USING (batch_header_id)
                WHERE b.company_id = ? AND b.site_id = ?' . $live . $cond('ba'), $bind($t)),
            'cycles' => $q("SELECT c.cycle_id, c.client_reference_id, c.batch_header_id, c.apartment_id, c.start_at, c.expected_harvest_date, c.cycle_status
                FROM crab_cycles c WHERE c.company_id = ? AND c.site_id = ?" . ($delta ? '' : " AND c.cycle_status IN ('GROWING', 'READY_HARVEST')") . $cond('c'), $bind($t)),
            'task_templates' => $q('SELECT tt.template_id, tt.template_code, tt.title, tt.description, tt.category, tt.frequency, tt.due_time,
                    tt.requires_photo, tt.subtask_scope, tt.checklist_items, tt.enabled_flag
                FROM crab_task_templates tt WHERE tt.company_id = ? AND tt.site_id = ?' . $cond('tt'), $bind($t)),
            'tasks' => $this->tasks(date('Y-m-d'), date('Y-m-d', strtotime('+3 days')), $from),
            'stock_virtual' => $q("SELECT q.warehouse_id, q.item_id, q.onhand_qty FROM mtl_onhand_quantities q
                JOIN crab_batch_headers_all b ON b.company_id = q.company_id AND b.virtual_warehouse_id = q.warehouse_id
                WHERE b.company_id = ? AND b.site_id = ? AND b.document_status IN ('ACTIVE', 'HARVESTING')" . $cond('q'), $bind($t)),
            'items' => $q("SELECT i.item_id, i.item_code, i.item_name, i.item_category, i.primary_uom_code, i.enabled_flag
                FROM mtl_items_all i WHERE i.company_id = ? AND i.item_category = 'FEED'" . $cond('i') . ' ORDER BY i.item_name', $bind([$t[0]])),
        ];
        $site = $this->db->query('SELECT water_thresholds, last_update_date >= ? AS changed FROM hr_organization_units WHERE company_id = ? AND site_id = ?', [$from ?? '1970-01-01', ...$t])->getRowArray();
        $out['water_thresholds'] = ! $delta || ($site['changed'] ?? 'f') === 't' ? json_decode($site['water_thresholds'] ?? '{}', true) : null;
        $out['my_racks']         = array_column($this->db->query(
            'SELECT r.rack_code FROM crab_rack_assignments ra JOIN crab_racks r USING (rack_id)
             WHERE ra.user_id = ? AND ra.company_id = ? AND ra.site_id = ? AND ra.end_date IS NULL ORDER BY r.sort_order',
            [$this->user['user_id'], ...$t],
        )->getResultArray(), 'rack_code');
        $out['sync_cursor'] = $cursor;

        return $out;
    }

    /** Tugas tambak dalam rentang tanggal + sub-tugas; is_mine = rak sub-tugas termasuk rak tanggung jawab pengguna. Delta: semua tugas tiap tanggal yang punya perubahan (HP mengganti tugas tanggal itu seluruhnya; tugas yang dihapus ubah-jadwal ikut hilang). */
    public function tasks(string $from, string $to, ?string $changedSince = null): array
    {
        $rows = $this->db->query(
            'SELECT h.task_header_id, h.batch_header_id, h.template_id, t.template_code, t.title, t.category, t.requires_photo, t.subtask_scope,
                    h.due_date, h.due_time, h.assigned_to, h.task_status, h.evidence_pending, h.completed_at, h.completed_by,
                    EXISTS (SELECT 1 FROM crab_task_lines l JOIN crab_rack_assignments ra ON ra.rack_id = l.rack_id AND ra.user_id = ? AND ra.end_date IS NULL
                            WHERE l.task_header_id = h.task_header_id) AS is_mine
             FROM crab_task_headers h JOIN crab_task_templates t USING (template_id)
             WHERE h.company_id = ? AND h.site_id = ? AND h.due_date BETWEEN ? AND ?
               AND (h.assigned_to IS NULL OR h.assigned_to = ?)' . ($changedSince === null ? '' : '
               AND h.due_date IN (SELECT x.due_date FROM crab_task_headers x WHERE x.company_id = h.company_id AND x.site_id = h.site_id AND x.last_update_date >= ?)') . '
             ORDER BY h.due_date, is_mine DESC, h.due_time NULLS LAST, h.task_header_id',
            array_merge([$this->user['user_id'], $this->user['company_id'], $this->user['site_id'], $from, $to, $this->user['user_id']], $changedSince === null ? [] : [$changedSince]),
        )->getResultArray();
        if ($rows === []) {
            return [];
        }
        $lines = [];
        foreach ($this->db->query(
            'SELECT l.task_line_id, l.task_header_id, l.rack_id, r.rack_code, l.step_key, l.done_at, l.done_by
             FROM crab_task_lines l LEFT JOIN crab_racks r USING (rack_id)
             WHERE l.task_header_id IN ? ORDER BY r.sort_order NULLS LAST, l.task_line_id',
            [array_column($rows, 'task_header_id')],
        )->getResultArray() as $l) {
            $lines[$l['task_header_id']][] = $l;
        }

        return array_map(static fn (array $h): array => $h + ['lines' => $lines[$h['task_header_id']] ?? []], $this->cast($rows));
    }

    /** Riwayat entri HP milik user ini (F-17), terbaru dulu; RETRY_LATER tidak tercatat (masih di antrean HP). */
    public function history(int $page, int $perPage): array
    {
        $rows = $this->db->query(
            'SELECT client_reference_id, endpoint, captured_at, sync_status, error_code, message, resolution, resolved_at
             FROM crab_sync_logs WHERE company_id = ? AND site_id = ? AND user_id = ?
             ORDER BY sync_log_id DESC LIMIT ? OFFSET ?',
            [$this->user['company_id'], $this->user['site_id'], $this->user['user_id'], $perPage, ($page - 1) * $perPage],
        )->getResultArray();

        return ['page' => $page, 'per_page' => $perPage, 'entries' => array_map(static fn (array $r): array => [
            'client_reference_id' => $r['client_reference_id'], 'kind' => \App\Services\Crab\Sync\SyncService::kind($r['endpoint']),
        ] + array_diff_key($r, ['client_reference_id' => 0, 'endpoint' => 0]), $rows)];
    }

    /** Box hasil pindai: rak, siklus aktif, 5 bobot terakhir. */
    public function apartment(string $code): array
    {
        $a = $this->db->query(
            'SELECT a.apartment_id, a.apartment_code, a.apartment_status, r.rack_id, r.rack_code, r.is_quarantine
             FROM crab_apartments a JOIN crab_racks r USING (rack_id)
             WHERE a.company_id = ? AND a.site_id = ? AND a.apartment_code = ? AND a.enabled_flag',
            [$this->user['company_id'], $this->user['site_id'], strtoupper(trim($code))],
        )->getRowArray() ?? throw new RuleException('APARTMENT_NOT_FOUND', 'Apartemen ' . strtoupper(trim($code)) . ' tidak ditemukan.', 404);
        $cycle = $this->db->query(
            "SELECT cycle_id, client_reference_id, batch_header_id, start_at, expected_harvest_date, cycle_status
             FROM crab_cycles WHERE apartment_id = ? AND cycle_status IN ('GROWING', 'READY_HARVEST')",
            [$a['apartment_id']],
        )->getRowArray();
        $weights = $cycle === null ? [] : $this->db->query(
            'SELECT weight_g, captured_at FROM crab_weight_samples WHERE cycle_id = ? ORDER BY captured_at DESC LIMIT 5',
            [$cycle['cycle_id']],
        )->getResultArray();

        return $this->cast([$a])[0] + ['cycle' => $cycle, 'weights' => $weights];
    }

    private function cast(array $rows): array
    {
        foreach ($rows as &$r) {
            foreach (self::BOOLS as $k) {
                if (isset($r[$k]) && is_string($r[$k])) {
                    $r[$k] = $r[$k] === 't';
                }
            }
            if (isset($r['checklist_items']) && is_string($r['checklist_items'])) {
                $r['checklist_items'] = json_decode($r['checklist_items'], true);
            }
        }

        return $rows;
    }
}
