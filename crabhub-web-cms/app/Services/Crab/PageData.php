<?php

namespace App\Services\Crab;

use App\Libraries\MenuAccess;
use App\Services\UserAuth;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use CodeIgniter\Database\BaseConnection;

/**
 * Data halaman web dari DB dengan kunci & bentuk JSON yang sama dengan stub frontend (kontrak /crab/ajax/*).
 * Semua query dibatasi tambak sesi (K-12: company_id + site_id). Status DB dipetakan ke label UI.
 * Postgres mengembalikan semua nilai sebagai string, jadi angka & boolean di-cast di sini.
 */
final class PageData
{
    private const BATCH_STATUS = ['ACTIVE' => 'berjalan', 'HARVESTING' => 'berjalan', 'CLOSED' => 'selesai', 'DRAFT' => 'direncanakan'];
    private const WEEKDAYS     = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
    private const MONTHS       = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    private const SR_TARGET    = 90; // PRD: SR ≥ 90%; di bawahnya jadi peringatan dini

    private BaseConnection $db;
    private ?array $batches = null;

    /** @param string|null $batchNum batch pilihan topbar (batch_num); kosong/tidak dikenal = batch berjalan */
    public function __construct(private string $companyId, private string $siteId, private ?string $batchNum = null, ?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    /** Kunci yang bisa diambil dari DB; kunci lain (catatan, analitik) tetap stub (K-10). */
    public function has(string $key): bool
    {
        return in_array($key, ['batches', 'apartments', 'alerts', 'tasksToday', 'feedStock', 'farm', 'workers', 'racks',
            'stockAdjustments', 'manualEntries', 'responsibilities', 'menus', 'thresholds', 'purchases', 'lastBoxNo', 'weightTrend',
            'conflicts', 'evidences', 'waterReports', 'harvestDrafts'], true);
    }

    public function get(string $key): mixed
    {
        return $this->{$key}();
    }

    /** Entri HP berstatus CONFLICT yang belum diputuskan (Catatan › Perlu ditinjau). */
    public function conflicts(): array
    {
        return array_map(static fn (array $r): array => ['id' => (int) $r['sync_log_id'], 'client_reference_id' => $r['client_reference_id'],
            'kind' => \App\Services\Crab\Sync\SyncService::kind($r['endpoint']), 'error_code' => $r['error_code'], 'message' => $r['message'],
            'captured_at' => $r['captured_at'], 'worker' => $r['user_name'] ?? $r['user_id'], 'payload' => json_decode($r['payload'], true)],
        $this->db->query(
            "SELECT l.sync_log_id, l.client_reference_id, l.endpoint, l.error_code, l.message, l.captured_at, l.user_id, l.payload, u.user_name
             FROM crab_sync_logs l LEFT JOIN fnd_user u USING (user_id)
             WHERE l.company_id = ? AND l.site_id = ? AND l.sync_status = 'CONFLICT' AND l.resolution IS NULL ORDER BY l.sync_log_id LIMIT 200",
            [$this->companyId, $this->siteId],
        )->getResultArray());
    }

    /** Jumlah untuk badge sidebar Catatan. */
    public function pendingReviews(): int
    {
        return (int) $this->db->query(
            "SELECT count(*) AS n FROM crab_sync_logs WHERE company_id = ? AND site_id = ? AND sync_status = 'CONFLICT' AND resolution IS NULL",
            [$this->companyId, $this->siteId],
        )->getRow()->n;
    }

    /** Foto bukti terbaru (300): filter tanggal/pekerja/rak/tugas di layar; gambar lewat crab/evidence/{id}/view. */
    public function evidences(): array
    {
        return array_map(static fn (array $r): array => ['id' => (int) $r['evidence_id'], 'source' => $r['source_doc_type'], 'sourceId' => $r['source_doc_id'] === null ? null : (int) $r['source_doc_id'],
            'task' => $r['task'], 'rack' => $r['rack'], 'worker' => $r['user_name'] ?? $r['created_by'], 'capturedAt' => $r['captured_at'],
            'status' => $r['upload_status'], 'archive' => $r['gdrive_status'], 'hasFile' => $r['local_path'] !== null || $r['gdrive_url'] !== null],
        $this->db->query(
            "SELECT e.evidence_id, e.source_doc_type, e.source_doc_id, e.captured_at, e.upload_status, e.gdrive_status, e.local_path, e.gdrive_url, e.created_by, u.user_name,
                    t.title AS task, COALESCE(rm.rack_code, rw.rack_code) AS rack
             FROM crab_evidences e LEFT JOIN fnd_user u ON u.user_id = e.created_by
             LEFT JOIN crab_task_headers th ON e.source_doc_type = 'TASK' AND th.task_header_id = e.source_doc_id
             LEFT JOIN crab_task_templates t ON t.template_id = th.template_id
             LEFT JOIN crab_mortalities m ON e.source_doc_type = 'MORTALITY' AND m.mortality_id = e.source_doc_id
             LEFT JOIN crab_apartments am ON am.apartment_id = m.apartment_id LEFT JOIN crab_racks rm ON rm.rack_id = am.rack_id
             LEFT JOIN crab_water_reports w ON e.source_doc_type = 'WATER_REPORT' AND w.water_report_id = e.source_doc_id
             LEFT JOIN crab_racks rw ON rw.rack_id = w.rack_id
             WHERE e.company_id = ? AND e.site_id = ? ORDER BY e.captured_at DESC LIMIT 300",
            [$this->companyId, $this->siteId],
        )->getResultArray());
    }

    /** Laporan masalah air yang belum selesai, terbaru dulu. */
    public function waterReports(): array
    {
        return array_map(static fn (array $r): array => ['id' => (int) $r['water_report_id'], 'rack' => $r['rack_code'], 'issue' => $r['issue'], 'note' => $r['note'],
            'status' => $r['report_status'], 'capturedAt' => $r['captured_at'], 'worker' => $r['user_name'] ?? $r['created_by']],
        $this->db->query(
            "SELECT w.water_report_id, r.rack_code, w.issue, w.note, w.report_status, w.captured_at, w.created_by, u.user_name
             FROM crab_water_reports w JOIN crab_racks r USING (rack_id) LEFT JOIN fnd_user u ON u.user_id = w.created_by
             WHERE w.company_id = ? AND w.site_id = ? AND w.report_status <> 'RESOLVED' ORDER BY w.captured_at DESC LIMIT 100",
            [$this->companyId, $this->siteId],
        )->getResultArray());
    }

    /** Panen dari HP yang belum diposting, dengan ringkasan per grade. */
    public function harvestDrafts(): array
    {
        $rows = $this->db->query(
            "SELECT h.harvest_header_id, h.harvest_num, h.harvest_date, b.batch_num, l.grade_code, count(*) AS qty, round(sum(l.weight_g) / 1000, 3) AS kg
             FROM crab_harvest_headers h JOIN crab_batch_headers_all b USING (batch_header_id) JOIN crab_harvest_lines l USING (harvest_header_id)
             WHERE h.company_id = ? AND h.site_id = ? AND h.document_status = 'DRAFT'
             GROUP BY h.harvest_header_id, b.batch_num, l.grade_code ORDER BY h.harvest_date, h.harvest_header_id, l.grade_code",
            [$this->companyId, $this->siteId],
        )->getResultArray();
        $out = [];
        foreach ($rows as $r) {
            $id        = (int) $r['harvest_header_id'];
            $out[$id] ??= ['id' => $id, 'number' => $r['harvest_num'], 'date' => $r['harvest_date'], 'batch' => $r['batch_num'], 'qty' => 0, 'kg' => 0.0, 'grades' => []];
            $out[$id]['qty'] += (int) $r['qty'];
            $out[$id]['kg']  = round($out[$id]['kg'] + (float) $r['kg'], 3);
            $out[$id]['grades'][] = ['grade' => $r['grade_code'], 'qty' => (int) $r['qty'], 'kg' => (float) $r['kg']];
        }

        return array_values($out);
    }

    /** Batch berjalan dulu (pilihan awal topbar), lalu terbaru. */
    public function batches(): array
    {
        return array_map(static fn (array $b): array => array_diff_key($b, ['batch_header_id' => 0]), $this->batchRows());
    }

    private function batchRows(): array
    {
        return $this->batches ??= array_map(fn (array $b): array => [
            'batch_header_id' => (int) $b['batch_header_id'],
            'id'              => $b['batch_num'],
            'name'            => $b['batch_name'],
            'status'          => self::BATCH_STATUS[$b['document_status']],
            'day'             => match ($b['document_status']) {
                'DRAFT'  => 0,
                'CLOSED' => (int) $b['duration_days'],
                default  => max(1, min((int) $b['duration_days'], (int) $b['day'])),
            },
            'totalDays'  => (int) $b['duration_days'],
            'apartments' => (int) $b['apartments'],
            'feedTime'     => $b['feed_time'] === null ? null : substr($b['feed_time'], 0, 5),
            'waterWeekday' => $b['water_check_weekday'] === null ? null : (int) $b['water_check_weekday'],
            'seedCost'     => $b['seed_unit_cost'] === null ? null : (float) $b['seed_unit_cost'],
            'sr'         => (int) $b['stocked'] > 0 ? round(100 * ((int) $b['stocked'] - (int) $b['dead']) / (int) $b['stocked'], 1) : null,
        ], $this->db->query(
            "SELECT b.batch_header_id, b.batch_num, b.batch_name, b.document_status, b.duration_days, b.feed_time, b.water_check_weekday, b.seed_unit_cost,
                    CURRENT_DATE - b.start_date + 1 AS day,
                    CASE WHEN b.document_status = 'DRAFT' THEN b.apartment_target ELSE b.apartment_count END AS apartments,
                    count(c.cycle_id) FILTER (WHERE c.cycle_status <> 'CANCELLED') AS stocked,
                    count(c.cycle_id) FILTER (WHERE c.cycle_status = 'DEAD') AS dead
             FROM crab_batch_headers_all b
             LEFT JOIN crab_cycles c ON c.batch_header_id = b.batch_header_id
             WHERE b.company_id = ? AND b.site_id = ? AND b.document_status <> 'CANCELLED'
             GROUP BY b.batch_header_id
             ORDER BY b.document_status IN ('ACTIVE', 'HARVESTING') DESC, b.start_date DESC",
            [$this->companyId, $this->siteId],
        )->getResultArray());
    }

    /** batch_header_id batch pilihan; null bila tambak belum punya batch. */
    private function batchId(): ?int
    {
        $rows = $this->batchRows();
        foreach ($rows as $b) {
            if ($b['id'] === $this->batchNum) {
                return $b['batch_header_id'];
            }
        }

        return $rows[0]['batch_header_id'] ?? null;
    }

    /**
     * Box fisik tambak dengan kondisi kepiting saat ini (siklus aktif), seperti stub.
     * shortcut: tidak per batch; riwayat box batch selesai menunggu data panen (Analitik, K-10).
     */
    public function apartments(): array
    {
        $rows = $this->db->query(
            "WITH water AS (
                 SELECT rack_id, max(captured_at) AS at FROM crab_water_quality_logs WHERE company_id = ? AND site_id = ? GROUP BY rack_id),
             feed AS (
                 SELECT source_doc_id AS batch_header_id, max(transaction_date) AS at FROM mtl_inventory_transactions
                 WHERE company_id = ? AND site_id = ? AND transaction_type = 'CRAB_FEED_USAGE' AND source_doc_type = 'BATCH'
                 GROUP BY source_doc_id)
             SELECT a.apartment_code, r.rack_code, r.is_quarantine, c.cycle_id, c.cycle_status, c.duration_days,
                    CURRENT_DATE - c.start_at::date AS day, s.seed_unit_cost, water.at AS water_at, feed.at AS feed_at,
                    COALESCE((SELECT w.weight_g FROM crab_weight_samples w WHERE w.cycle_id = c.cycle_id ORDER BY w.captured_at DESC LIMIT 1),
                             s.initial_weight_g) AS weight_g
             FROM crab_apartments a
             JOIN crab_racks r ON r.rack_id = a.rack_id
             LEFT JOIN crab_cycles c ON c.apartment_id = a.apartment_id AND c.cycle_status IN ('GROWING', 'READY_HARVEST')
             LEFT JOIN crab_stockings s ON s.cycle_id = c.cycle_id
             LEFT JOIN water ON water.rack_id = r.rack_id
             LEFT JOIN feed ON feed.batch_header_id = c.batch_header_id
             WHERE a.company_id = ? AND a.site_id = ? AND a.enabled_flag AND r.enabled_flag
             ORDER BY a.apartment_code",
            array_merge(...array_fill(0, 3, [$this->companyId, $this->siteId])),
        )->getResultArray();

        return array_map(function (array $a): array {
            $filled = $a['cycle_id'] !== null;
            $day    = $filled ? (int) $a['day'] : null;

            return [
                'code'   => $a['apartment_code'],
                'rack'   => $a['rack_code'],
                'status' => match (true) {
                    ! $filled                                                               => 'kosong',
                    $a['is_quarantine'] === 't'                                             => 'perlu cek',
                    $a['cycle_status'] === 'READY_HARVEST' || $day >= (int) $a['duration_days'] => 'siap panen',
                    default                                                                 => 'terisi',
                },
                'weightG'        => $filled ? (float) $a['weight_g'] : null,
                'day'            => $day,
                'lastFeed'       => $filled ? $this->when($a['feed_at']) : null,
                'lastWaterCheck' => $filled ? $this->when($a['water_at'], false) : null,
                'costIdr'        => $filled ? (float) $a['seed_unit_cost'] : 0,
                'revenueIdr'     => null, // proyeksi pendapatan butuh harga jual (Analitik, K-10)
            ];
        }, $rows);
    }

    /** Peringatan dini: air di luar ambang (cek terakhir per rak), SR batch berjalan < 90%, box siap panen, stok pakan menipis. */
    public function alerts(): array
    {
        $alerts = [];
        $water  = $this->db->query(
            "SELECT DISTINCT ON (q.rack_id) r.rack_code, q.is_out_of_range, q.temperature_c, q.salinity_ppt, q.dissolved_oxygen, q.ph,
                    q.action_advice, q.captured_at
             FROM crab_water_quality_logs q JOIN crab_racks r USING (rack_id)
             WHERE q.company_id = ? AND q.site_id = ? AND r.enabled_flag
             ORDER BY q.rack_id, q.captured_at DESC",
            [$this->companyId, $this->siteId],
        )->getResultArray();
        foreach ($water as $w) {
            if ($w['is_out_of_range'] === 't') {
                $alerts[] = ['id' => 'air-' . $w['rack_code'], 'level' => 'danger', 'title' => "Kualitas air Rak {$w['rack_code']} di luar ambang",
                    'detail' => trim($this->waterSummary($w) . '. ' . ($w['action_advice'] ?? '')) . ' (' . $this->when($w['captured_at']) . ')', 'apt' => null];
            }
        }

        foreach ($this->batchRows() as $b) {
            if ($b['status'] === 'berjalan' && $b['sr'] !== null && $b['sr'] < self::SR_TARGET) {
                $alerts[] = ['id' => 'sr-' . $b['id'], 'level' => 'danger', 'title' => "Survival rate {$b['id']} " . $this->num($b['sr']) . '%',
                    'detail' => 'Di bawah target ' . self::SR_TARGET . '%. Periksa catatan mortalitas dan kualitas air rak.', 'apt' => null];
            }
        }

        $ready = $this->db->query(
            "SELECT a.apartment_code FROM crab_cycles c JOIN crab_apartments a USING (apartment_id)
             WHERE c.company_id = ? AND c.site_id = ? AND c.cycle_status IN ('GROWING', 'READY_HARVEST')
               AND (c.cycle_status = 'READY_HARVEST' OR CURRENT_DATE - c.start_at::date >= c.duration_days)
             ORDER BY a.apartment_code",
            [$this->companyId, $this->siteId],
        )->getResultArray();
        if ($ready !== []) {
            $alerts[] = ['id' => 'panen', 'level' => 'amber', 'title' => count($ready) . ' apartemen siap panen',
                'detail' => 'Mencapai akhir masa pembesaran; jadwalkan panen.', 'apt' => $ready[0]['apartment_code']];
        }

        foreach ($this->feedStock() as $f) {
            if ($f['stock'] <= $f['minStock']) {
                $alerts[] = ['id' => 'pakan-' . $f['id'], 'level' => 'amber', 'title' => "Stok {$f['name']} menipis",
                    'detail' => 'Sisa ' . $this->num($f['stock']) . " {$f['unit']}, minimum " . $this->num($f['minStock']) . " {$f['unit']}.", 'apt' => null];
            }
        }

        return $alerts;
    }

    /**
     * Rata-rata bobot sampel per hari batch pilihan (Beranda › Tren bobot): [[hari, gram], ...] urut hari.
     * Hari 1 = tanggal mulai batch, sama dengan batches().day.
     */
    public function weightTrend(): array
    {
        $batch = $this->batchId();

        return $batch === null ? [] : array_map(static fn (array $r): array => [(int) $r['day'], (float) $r['g']], $this->db->query(
            'SELECT w.captured_at::date - b.start_date + 1 AS day, round(avg(w.weight_g), 1) AS g
             FROM crab_weight_samples w JOIN crab_batch_headers_all b ON b.batch_header_id = w.batch_header_id
             WHERE w.batch_header_id = ? GROUP BY 1 ORDER BY 1',
            [$batch],
        )->getResultArray());
    }

    /** shortcut: eksekusi tugas harian datang dari aplikasi mobile (belum ada); halaman menampilkan keadaan kosong. */
    public function tasksToday(): array
    {
        return [];
    }

    /** Pakan di gudang fisik tambak; harga = rata-rata tertimbang; pemakaian harian = rata-rata 7 hari terakhir. */
    public function feedStock(): array
    {
        return array_map(static fn (array $f): array => [
            'id'         => $f['item_id'],
            'name'       => $f['item_name'],
            'type'       => $f['item_type'] ?? '',
            'unit'       => strtolower($f['primary_uom_code']),
            'stock'      => (float) $f['stock'],
            'dailyUsage' => round((float) $f['used'] / 7, 3),
            'minStock'   => (float) $f['min_stock_qty'],
            'price'      => round((float) $f['price']),
        ], $this->db->query(
            "SELECT i.item_id, i.item_name, i.item_type, i.primary_uom_code, i.min_stock_qty,
                    COALESCE(sum(o.onhand_qty), 0) AS stock,
                    COALESCE(sum(o.onhand_qty * o.item_cost) / NULLIF(sum(o.onhand_qty), 0), max(o.item_cost), 0) AS price,
                    COALESCE((SELECT -sum(t.transaction_qty) FROM mtl_inventory_transactions t
                              WHERE t.company_id = i.company_id AND t.site_id = ? AND t.item_id = i.item_id
                                AND t.transaction_type = 'CRAB_FEED_USAGE' AND t.transaction_date >= CURRENT_DATE - 6), 0) AS used
             FROM mtl_items_all i
             LEFT JOIN mtl_onhand_quantities o ON o.company_id = i.company_id AND o.item_id = i.item_id
                  AND o.warehouse_id IN (SELECT warehouse_id FROM hr_organization_io
                                         WHERE company_id = ? AND site_id = ? AND NOT is_virtual_warehouse AND enabled_flag)
             WHERE i.company_id = ? AND i.item_category = 'FEED' AND i.enabled_flag
             GROUP BY i.item_id
             ORDER BY i.item_code",
            [$this->siteId, $this->companyId, $this->siteId, $this->companyId],
        )->getResultArray());
    }

    public function farm(): array
    {
        $f = $this->db->query(
            'SELECT site_name, owner_name, location FROM hr_organization_units WHERE company_id = ? AND site_id = ?',
            [$this->companyId, $this->siteId],
        )->getRowArray();

        return ['name' => $f['site_name'] ?? '', 'owner' => $f['owner_name'] ?? '', 'location' => $f['location'] ?? ''];
    }

    /** Ambang air tambak (Profil) untuk peringatan di input manual; server tetap menilai sendiri saat menyimpan. */
    public function thresholds(): array
    {
        $t = $this->db->query('SELECT water_thresholds FROM hr_organization_units WHERE company_id = ? AND site_id = ?', [$this->companyId, $this->siteId])->getRow();

        return array_map('floatval', json_decode($t->water_thresholds ?? '{}', true));
    }

    /** Pekerja lapangan tambak ini (urut saat diberi peran) dengan rak tanggung jawab aktif. */
    public function workers(): array
    {
        return array_map(static fn (array $w): array => [
            'id'     => $w['user_id'],
            'name'   => $w['user_name'],
            'role'   => $w['responsibility_name'],
            'racks'  => json_decode($w['racks'], true),
            'active' => $w['enabled_flag'] === 't',
        ], $this->db->query(
            "SELECT u.user_id, u.user_name, u.enabled_flag, resp.responsibility_name,
                    COALESCE(json_agg(r.rack_code ORDER BY r.sort_order) FILTER (WHERE r.rack_id IS NOT NULL), '[]') AS racks
             FROM fnd_user u
             JOIN fnd_user_org o ON o.user_id = u.user_id AND o.company_id = ? AND o.site_id = ? AND o.enabled_flag
             JOIN fnd_resp_groups g ON g.user_id = u.user_id AND g.end_date IS NULL AND g.responsibility_id = 'CRAB_WORKER'
             JOIN fnd_responsibility resp ON resp.responsibility_id = g.responsibility_id
             LEFT JOIN crab_rack_assignments ra ON ra.user_id = u.user_id AND ra.end_date IS NULL
             LEFT JOIN crab_racks r ON r.rack_id = ra.rack_id AND r.company_id = o.company_id AND r.site_id = o.site_id AND r.enabled_flag
             GROUP BY u.user_id, g.id, resp.responsibility_name
             ORDER BY g.id",
            [$this->companyId, $this->siteId],
        )->getResultArray());
    }

    /**
     * Label QR box aktif tambak (F-13, K-11), satu rak atau semua. Isi QR = URL a/<kode> yang tetap selama domain tetap,
     * jadi label cetak ulang sama dengan yang sudah tertempel.
     *
     * @return list<array{code: string, rack: string, src: string}> src = data URI SVG
     */
    public function labels(?string $rack): array
    {
        $options = new QROptions(['outputType' => QROutputInterface::MARKUP_SVG, 'eccLevel' => EccLevel::M, 'drawLightModules' => false, 'svgAddXmlHeader' => false]);

        // QRCode baru per label: render() menumpuk segmen data pada instance yang sama.
        return array_map(static fn (array $a): array => ['code' => $a['apartment_code'], 'rack' => $a['rack_code'], 'src' => (new QRCode($options))->render(site_url('a/' . $a['apartment_code']))],
            $this->db->query(
                'SELECT a.apartment_code, r.rack_code FROM crab_apartments a JOIN crab_racks r ON r.rack_id = a.rack_id
                 WHERE a.company_id = ? AND a.site_id = ? AND a.enabled_flag AND r.enabled_flag AND (? IS NULL OR r.rack_code = ?)
                 ORDER BY r.is_quarantine, r.sort_order, a.apartment_code',
                [$this->companyId, $this->siteId, $rack, $rack],
            )->getResultArray());
    }

    /** Nomor box tertinggi perusahaan, termasuk box terhapus (tidak dipakai ulang): pratinjau kode di Generate box. */
    public function lastBoxNo(): int
    {
        return (int) $this->db->query("SELECT coalesce(max(substring(apartment_code FROM 4)::int), 0) AS n FROM crab_apartments WHERE company_id = ? AND apartment_code ~ '^AP-[0-9]+$'", [$this->companyId])->getRow()->n;
    }

    public function racks(): array
    {
        return array_map(static fn (array $r): array => [
            'code'         => $r['rack_code'],
            'isQuarantine' => $r['is_quarantine'] === 't',
            'capacity'     => (int) $r['capacity'],
            'note'         => $r['remarks'] ?? '',
            'createdAt'    => substr($r['creation_date'], 0, 10),
        ], $this->db->query(
            'SELECT rack_code, is_quarantine, capacity, remarks, creation_date FROM crab_racks
             WHERE company_id = ? AND site_id = ? AND enabled_flag ORDER BY is_quarantine, sort_order, rack_code',
            [$this->companyId, $this->siteId],
        )->getResultArray());
    }

    /** shortcut: 100 dokumen terbaru; KPI "bulan ini" di halaman menghitung dari daftar ini. */
    public function stockAdjustments(): array
    {
        return array_map(static fn (array $s): array => [
            'id'     => $s['transaction_id'],
            'docNo'  => $s['doc_num'] ?? '',
            'item'   => $s['item_name'],
            'qtyKg'  => (float) $s['transaction_qty'],
            'reason' => $s['reason_code'],
            'note'   => $s['remarks'] ?? '',
            'by'     => $s['user_name'] ?? $s['posted_by'] ?? '',
            'date'   => substr($s['transaction_date'], 0, 10),
            'status' => $s['document_status'],
        ], $this->db->query(
            "SELECT t.transaction_id, t.doc_num, i.item_name, t.transaction_qty, t.reason_code, t.remarks, t.posted_by, u.user_name,
                    t.transaction_date, t.document_status
             FROM mtl_inventory_transactions t
             JOIN mtl_items_all i ON i.item_id = t.item_id
             LEFT JOIN fnd_user u ON u.user_id = t.posted_by
             WHERE t.company_id = ? AND t.site_id = ? AND t.transaction_type = 'ADJUSTMENT'
             ORDER BY t.transaction_date DESC, t.transaction_id DESC
             LIMIT 100",
            [$this->companyId, $this->siteId],
        )->getResultArray());
    }

    /** 6 penerimaan pakan terakhir (RECEIPT); pemasok ditulis di catatan karena buku stok tidak punya kolom pemasok. */
    public function purchases(): array
    {
        return array_map(static fn (array $p): array => [
            'docNo' => $p['doc_num'] ?? '',
            'date'  => substr($p['transaction_date'], 0, 10),
            'item'  => $p['item_name'],
            'qty'   => (float) $p['transaction_qty'],
            'unit'  => strtolower($p['uom_code']),
            'price' => (float) $p['unit_cost'],
            'note'  => $p['remarks'] ?? '',
        ], $this->db->query(
            "SELECT t.doc_num, t.transaction_date, i.item_name, t.transaction_qty, t.uom_code, t.unit_cost, t.remarks
             FROM mtl_inventory_transactions t JOIN mtl_items_all i ON i.item_id = t.item_id
             WHERE t.company_id = ? AND t.site_id = ? AND t.transaction_type = 'RECEIPT' AND i.item_category = 'FEED'
             ORDER BY t.transaction_date DESC, t.transaction_id DESC LIMIT 6",
            [$this->companyId, $this->siteId],
        )->getResultArray());
    }

    /** 30 entri lapangan terbaru batch pilihan (tebar, bobot, air, mortalitas); device_id null = entri web (F-23). */
    public function manualEntries(): array
    {
        $batch = $this->batchId();
        if ($batch === null) {
            return [];
        }
        $rows = $this->db->query(
            "SELECT * FROM (
                 SELECT 'tebar' AS type, s.stocking_id AS pk, a.apartment_code AS apt, NULL AS rack, s.captured_at, s.device_id, s.created_by,
                        s.initial_weight_g AS weight_g, s.seed_unit_cost AS cost, NULL AS cause,
                        NULL::numeric AS temperature_c, NULL::numeric AS salinity_ppt, NULL::numeric AS dissolved_oxygen, NULL::numeric AS ph
                 FROM crab_stockings s JOIN crab_apartments a ON a.apartment_id = s.apartment_id WHERE s.batch_header_id = ?
                 UNION ALL
                 SELECT 'bobot', w.weight_sample_id, a.apartment_code, NULL, w.captured_at, w.device_id, w.created_by, w.weight_g, NULL, NULL,
                        NULL, NULL, NULL, NULL
                 FROM crab_weight_samples w JOIN crab_cycles c ON c.cycle_id = w.cycle_id JOIN crab_apartments a ON a.apartment_id = c.apartment_id
                 WHERE w.batch_header_id = ?
                 UNION ALL
                 SELECT 'air', q.water_log_id, NULL, r.rack_code, q.captured_at, q.device_id, q.created_by, NULL, NULL, NULL,
                        q.temperature_c, q.salinity_ppt, q.dissolved_oxygen, q.ph
                 FROM crab_water_quality_logs q JOIN crab_racks r ON r.rack_id = q.rack_id WHERE q.batch_header_id = ?
                 UNION ALL
                 SELECT 'mortalitas', m.mortality_id, a.apartment_code, NULL, m.captured_at, m.device_id, m.created_by, NULL, NULL, m.cause,
                        NULL, NULL, NULL, NULL
                 FROM crab_mortalities m JOIN crab_apartments a ON a.apartment_id = m.apartment_id WHERE m.batch_header_id = ?
             ) e
             LEFT JOIN fnd_user u ON u.user_id = e.created_by
             ORDER BY e.captured_at DESC, e.pk DESC
             LIMIT 30",
            [$batch, $batch, $batch, $batch],
        )->getResultArray();

        return array_map(fn (array $e): array => [
            'id'                                     => $e['type'] . '-' . $e['pk'],
            'type'                                   => $e['type'],
            $e['type'] === 'air' ? 'rack' : 'apt'    => $e['type'] === 'air' ? $e['rack'] : $e['apt'],
            'summary'                                => match ($e['type']) {
                'tebar'      => 'Tebar bibit ' . $this->num((float) $e['weight_g']) . ' g · Rp ' . number_format((float) $e['cost'], 0, ',', '.'),
                'bobot'      => 'Bobot ' . $this->num((float) $e['weight_g']) . ' g',
                'air'        => $this->waterSummary($e),
                'mortalitas' => 'Mati · ' . $e['cause'],
            },
            'by'     => $e['user_name'] ?? $e['created_by'] ?? '',
            'time'   => $this->when($e['captured_at']),
            'source' => $e['device_id'] === null ? 'web' : 'mobile',
        ], $rows);
    }

    /** Peran dengan akun tambak ini dan hak menunya (fnd_resp_role, sama dengan MenuAccess). */
    public function responsibilities(): array
    {
        $rows  = $this->db->query(
            "SELECT r.responsibility_id, r.responsibility_name, r.description,
                    COALESCE(json_agg(json_build_object('id', u.user_id, 'name', u.user_name, 'email', u.email_address, 'active', u.enabled_flag) ORDER BY g.id) FILTER (WHERE u.user_id IS NOT NULL), '[]') AS users
             FROM fnd_responsibility r
             LEFT JOIN fnd_resp_groups g ON g.responsibility_id = r.responsibility_id AND g.end_date IS NULL
                  AND EXISTS (SELECT 1 FROM fnd_user_org o WHERE o.user_id = g.user_id AND o.company_id = ? AND o.site_id = ? AND o.enabled_flag)
             LEFT JOIN fnd_user u ON u.user_id = g.user_id
             WHERE r.enabled_flag
             GROUP BY r.responsibility_id",
            [$this->companyId, $this->siteId],
        )->getResultArray();
        $order = array_flip(array_keys(UserAuth::ROLE));
        usort($rows, static fn (array $a, array $b): int => [$order[$a['responsibility_id']] ?? 99, $a['responsibility_id']]
            <=> [$order[$b['responsibility_id']] ?? 99, $b['responsibility_id']]);

        return array_map(static fn (array $r): array => [
            'id'          => $r['responsibility_id'],
            'label'       => $r['responsibility_name'],
            'description' => $r['description'] ?? '',
            'users'       => json_decode($r['users'], true),
            'rights'      => (object) MenuAccess::rights(UserAuth::ROLE[$r['responsibility_id']] ?? null),
        ], $rows);
    }

    /** Menu web & mobile; parent hanya bila menu induknya ada (menu mobile 'm.*' tanpa induk). */
    public function menus(): array
    {
        return array_map(static fn (array $m): array => array_filter([
            'id'       => $m['id'],
            'label'    => $m['menu_label'],
            'formType' => $m['form_type'],
            'parent'   => $m['parent'],
        ], static fn ($v): bool => $v !== null), $this->db->query(
            "SELECT m.menu_id || CASE WHEN m.sub_menu_id = '' THEN '' ELSE '.' || m.sub_menu_id END AS id, m.menu_label, m.form_type,
                    CASE WHEN EXISTS (SELECT 1 FROM fnd_menu p WHERE m.sub_menu_id <> '' AND p.app_id = m.app_id
                                      AND p.menu_id = m.menu_id AND p.sub_menu_id = '') THEN m.menu_id END AS parent
             FROM fnd_menu m WHERE m.app_id = 'CRAB' AND m.enabled_flag ORDER BY m.sort_order",
        )->getResultArray());
    }

    private function waterSummary(array $w): string
    {
        return 'Suhu ' . $this->num((float) $w['temperature_c']) . ' °C · Salinitas ' . $this->num((float) $w['salinity_ppt'])
            . ' ppt · DO ' . $this->num((float) $w['dissolved_oxygen']) . ' mg/L' . ($w['ph'] === null ? '' : ' · pH ' . $this->num((float) $w['ph']));
    }

    /** Angka gaya Indonesia tanpa nol berlebih: 29.5 → "29,5", 22 → "22". */
    private function num(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, ',', '.'), '0'), ',');
    }

    /** Waktu relatif seperti stub: "Hari ini 06.20", "Kemarin 16.20", "Sen 06.30" (≤ 6 hari), selebihnya "12 Nov". */
    private function when(?string $ts, bool $withTime = true): ?string
    {
        if ($ts === null) {
            return null;
        }
        $t    = strtotime($ts);
        $days = (int) ((strtotime(date('Y-m-d')) - strtotime(date('Y-m-d', $t))) / 86400);
        $time = $withTime ? ' ' . date('H.i', $t) : '';

        return match (true) {
            $days === 0 => 'Hari ini' . $time,
            $days === 1 => 'Kemarin' . $time,
            $days > 1 && $days <= 6 => self::WEEKDAYS[(int) date('w', $t)] . $time,
            default => (int) date('j', $t) . ' ' . self::MONTHS[(int) date('n', $t) - 1],
        };
    }
}
