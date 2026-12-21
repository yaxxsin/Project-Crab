<?php

namespace App\Database\Seeds;

use App\Services\Crab\DocSequenceService;
use App\Services\Crab\StockService;
use App\Services\UserAuth;
use CodeIgniter\Database\Seeder;
use RuntimeException;

/**
 * Data contoh dev/tes, setara stub frontend (tambak Muara Sari, 360 box, 3 batch) dengan tanggal relatif hari ini.
 * Deterministik (mt_srand tetap) supaya tes & tampilan stabil. Tidak boleh dijalankan di produksi.
 *
 *   php spark migrate --all && php spark db:seed DevSeeder
 */
class DevSeeder extends Seeder
{
    public const COMPANY  = 'PT104';
    public const SITE     = 'MUARASARI';
    public const WAREHOUSE = 'MSR-GUDANG';

    /** Sandi semua akun contoh (≥ 10 karakter, LLD §8). Hanya dev/tes: seeder ini menolak jalan di produksi. */
    public const PASSWORD = 'crabhub-demo';

    /** user_id => [nama, email, responsibility, rak tanggung jawab]. */
    public const USERS = [
        'HENDRA' => ['Hendra Wijaya', 'hendra@muarasari.id', 'CRAB_OWNER', null],
        'NADIA'  => ['Nadia Rahman', 'nadia@muarasari.id', 'CRAB_MANAGER', null],
        'RUDI'   => ['Rudi Hartono', 'rudi@muarasari.id', 'CRAB_WORKER', 'A'],
        'SITI'   => ['Siti Aminah', 'siti@muarasari.id', 'CRAB_WORKER', 'B'],
        'ANDI'   => ['Andi Pratama', 'andi@muarasari.id', 'CRAB_WORKER', 'C'],
        'DEWI'   => ['Dewi Lestari', 'dewi@muarasari.id', 'CRAB_WORKER', 'D'],
    ];

    /** kode => [jumlah box, karantina?, catatan]. Karantina 36/360 = 10% (PRD §8). */
    private const RACKS = [
        'A'         => [90, false, 'Sisi utara, dekat tandon air laut.'],
        'B'         => [90, false, null],
        'C'         => [90, false, 'Dua box retak, tunggu penggantian.'],
        'D'         => [54, false, 'Baru terisi 54 box.'],
        'Karantina' => [36, true, 'Terpisah dari rak produksi; tidak dipakai untuk tebar.'],
    ];

    /** kode => [nama, jenis, stok minimum, pemakaian/hari (kg), [[hari relatif, kg, harga/kg], ...] penerimaan]. */
    private const FEEDS = [
        'PKN-PELET'   => ['Pelet Kepiting Premium', 'pelet', 15, 3.2, [[-20, 100, 27000], [-11, 25, 29000]]],
        'PKN-RUCAH'   => ['Ikan Rucah Segar', 'segar', 10, 5.0, [[-20, 60, 12000], [-11, 60, 12500]]],
        'PKN-VITAMIN' => ['Vitamin & Mineral Mix', 'suplemen', 1, 0.4, [[-20, 12, 85000]]],
        'PKN-KERANG'  => ['Kerang Halus', 'segar', 5, 1.8, [[-20, 45, 15000]]],
    ];

    /** [hari relatif, item, kg (+/-), alasan, catatan] — adjustment stok gudang tambak. */
    private const ADJUSTMENTS = [
        [-18, 'PKN-RUCAH', 1.2, 'hitung', null],
        [-15, 'PKN-PELET', -3, 'lainnya', 'Karung bocor saat hujan'],
        [-12, 'PKN-VITAMIN', -0.2, 'tumpah', null],
        [-10, 'PKN-KERANG', -0.8, 'kedaluwarsa', null],
        [-6, 'PKN-PELET', 2, 'hitung', null],
        [-2, 'PKN-RUCAH', -1.5, 'rusak', null],
    ];

    private const MONTHS = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    /** Batch berjalan dimulai 17 hari lalu: hari ini = hari ke-18 dari 30. */
    private const ACTIVE_DAY = 18;

    /** false (DevEmptySeeder): tanpa rak, batch, stok, siklus & catatan lapangan contoh. */
    protected bool $sampleData = true;

    private DocSequenceService $seq;
    private StockService $stock;
    private string $today;

    public function run(): void
    {
        if (ENVIRONMENT === 'production') {
            throw new RuntimeException('DevSeeder berisi akun & data contoh; tidak boleh dijalankan di produksi.');
        }
        $this->call(FoundationSeeder::class);
        if ($this->db->table('hr_organizations')->where('company_id', self::COMPANY)->countAllResults() > 0) {
            throw new RuntimeException('Data contoh sudah ada. Kosongkan dulu: php spark migrate:refresh --all');
        }

        mt_srand(20261207);
        $this->seq   = new DocSequenceService($this->db);
        $this->stock = new StockService($this->db);
        $this->today = date('Y-m-d');

        $this->db->transException(true)->transStart();
        $this->organization();
        $this->users();
        if ($this->sampleData) {
            $apartments = $this->racksAndApartments();
            $items      = $this->items();
            [, $active] = $this->batches();
            $this->stockFlow($items, $active);
            $this->cycles($active, $apartments, $items['BIBIT']);
            $this->waterLogs($active);
            $this->taskTemplates();
            $this->costs($active);
        } else {
            $this->items();         // jenis pakan & bibit: belum ada layar untuk membuatnya
            $this->taskTemplates(); // SOP bawaan
        }
        if (! $this->db->transComplete()) {
            throw new RuntimeException('DevSeeder dibatalkan: transaksi gagal.');
        }
    }

    /** Tanggal relatif hari ini: day(-3, '06:30') => 'Y-m-d 06:30:00'; tanpa jam => 'Y-m-d'. */
    private function day(int $offset, ?string $time = null): string
    {
        $date = date('Y-m-d', strtotime("{$this->today} {$offset} days"));

        return $time === null ? $date : "{$date} {$time}:00";
    }

    private function tenant(array $row, string $by = 'HENDRA'): array
    {
        return ['company_id' => self::COMPANY, 'site_id' => self::SITE, 'created_by' => $by, 'last_updated_by' => $by] + $row;
    }

    private function organization(): void
    {
        $this->db->table('hr_organizations')->insert(['company_id' => self::COMPANY, 'company_name' => 'PT 104 Grup', 'created_by' => 'HENDRA']);
        $this->db->table('hr_organization_units')->insert($this->tenant([
            'site_name' => 'Muara Sari', 'owner_name' => 'Hendra Wijaya', 'location' => 'Tarakan, Kalimantan Utara',
        ]));
        $this->db->table('hr_organization_io')->insert($this->tenant([
            'warehouse_id' => self::WAREHOUSE, 'warehouse_name' => 'Gudang pakan Muara Sari',
        ]));
    }

    private function users(): void
    {
        $hash = UserAuth::hash(self::PASSWORD);
        foreach (self::USERS as $id => [$name, $email, $resp]) {
            $this->db->table('fnd_user')->insert(['user_id' => $id, 'user_name' => $name, 'email_address' => $email, 'user_password' => $hash, 'created_by' => 'HENDRA']);
            $this->db->table('fnd_resp_groups')->insert(['user_id' => $id, 'responsibility_id' => $resp, 'start_date' => $this->day(-90), 'created_by' => 'HENDRA']);
            $this->db->table('fnd_user_org')->insert(['user_id' => $id, 'company_id' => self::COMPANY, 'site_id' => self::SITE, 'created_by' => 'HENDRA']);
            $this->db->table('fnd_user_io')->insert(['user_id' => $id, 'company_id' => self::COMPANY, 'warehouse_id' => self::WAREHOUSE, 'created_by' => 'HENDRA']);
        }
    }

    /** @return array<string, list<array{id: int, code: string}>> box per kode rak, plus 'rackId' per rak */
    private function racksAndApartments(): array
    {
        $out = [];
        $no  = 0;
        $order = 0;
        foreach (self::RACKS as $code => [$count, $quarantine, $note]) {
            $this->db->table('crab_racks')->insert($this->tenant([
                'rack_code' => $code, 'rack_name' => $quarantine ? 'Rak Karantina' : "Rak {$code}", 'is_quarantine' => $quarantine,
                'sort_order' => $order += 10, 'capacity' => 90, 'remarks' => $note, 'creation_date' => $this->day(-120, '08:00'),
            ]));
            $rackId = (int) $this->db->insertID();
            $boxes  = [];
            for ($i = 0; $i < $count; $i++) {
                $num     = sprintf('%04d', ++$no);
                $boxes[] = $this->tenant(['rack_id' => $rackId, 'apartment_code' => "AP-{$num}", 'apartment_number' => $num]);
            }
            $this->db->table('crab_apartments')->insertBatch($boxes);
            $out[$code] = ['rackId' => $rackId, 'boxes' => $this->db->table('crab_apartments')->select('apartment_id AS id, apartment_code AS code')
                ->where('rack_id', $rackId)->orderBy('apartment_code')->get()->getResultArray()];
        }

        foreach ($this->workerByRack() as $rack => $id) {
            $this->db->table('crab_rack_assignments')->insert($this->tenant(['rack_id' => $out[$rack]['rackId'], 'user_id' => $id, 'start_date' => $this->day(-60)]));
        }

        return $out;
    }

    /** @return array<string, string> kode rak => user_id pekerja */
    private function workerByRack(): array
    {
        $out = [];
        foreach (self::USERS as $id => [, , , $rack]) {
            if ($rack !== null) {
                $out[$rack] = $id;
            }
        }

        return $out;
    }

    /** @return array<string, int> item_code => item_id */
    private function items(): array
    {
        $ids = [];
        $this->db->table('mtl_items_all')->insert([
            'company_id' => self::COMPANY, 'item_code' => 'BIBIT', 'item_name' => 'Bibit kepiting bakau', 'item_category' => 'SEED',
            'primary_uom_code' => 'EKOR', 'created_by' => 'HENDRA',
        ]);
        $ids['BIBIT'] = (int) $this->db->insertID();
        foreach (self::FEEDS as $code => [$name, $type, $min]) {
            $this->db->table('mtl_items_all')->insert([
                'company_id' => self::COMPANY, 'item_code' => $code, 'item_name' => $name, 'item_category' => 'FEED', 'item_type' => $type,
                'primary_uom_code' => 'KG', 'min_stock_qty' => $min, 'created_by' => 'HENDRA',
            ]);
            $ids[$code] = (int) $this->db->insertID();
        }

        return $ids;
    }

    /** @return array{0: array, 1: array, 2: array} [selesai, berjalan, direncanakan] berisi kolom batch + 'id' */
    private function batches(): array
    {
        $activeStart = -(self::ACTIVE_DAY - 1);
        $defs        = [
            ['start' => $activeStart - 48, 'status' => 'CLOSED', 'count' => 340, 'close' => $activeStart - 16],
            ['start' => $activeStart, 'status' => 'ACTIVE', 'count' => 360, 'close' => null],
            ['start' => $activeStart + 42, 'status' => 'DRAFT', 'count' => 0, 'close' => null],
        ];
        $out = [];
        foreach ($defs as $d) {
            $start = $this->day($d['start']);
            // Nomor diberikan saat batch dibuat: rencana = hari ini, lainnya = sehari sebelum mulai.
            $num   = $this->seq->next(self::COMPANY, 'CRB', date: $d['status'] === 'DRAFT' ? $this->today : $this->day($d['start'] - 1));
            $vwh   = null;
            if ($d['status'] !== 'DRAFT') {
                $vwh = 'VB-' . substr($num, 4);
                $this->db->table('hr_organization_io')->insert($this->tenant([
                    'warehouse_id' => $vwh, 'warehouse_name' => "Gudang virtual {$num}", 'is_virtual_warehouse' => true,
                    'enabled_flag' => $d['status'] === 'ACTIVE',
                ]));
            }
            $row = $this->tenant([
                'batch_num' => $num, 'batch_name' => 'Batch ' . self::MONTHS[(int) date('n', strtotime($start))] . ' ' . date('Y', strtotime($start)),
                'warehouse_id' => self::WAREHOUSE, 'virtual_warehouse_id' => $vwh, 'apartment_target' => 360, 'apartment_count' => $d['count'],
                'duration_days' => 30, 'seed_unit_cost' => $d['status'] === 'DRAFT' ? null : 3500, 'feed_time' => '06:00', 'water_check_weekday' => 1, 'start_date' => $start,
                'close_date' => $d['close'] === null ? null : $this->day($d['close']), 'document_status' => $d['status'],
                'posted_by' => $d['status'] === 'DRAFT' ? null : 'HENDRA', 'posted_date' => $d['status'] === 'DRAFT' ? null : $this->day($d['start'] - 1, '15:00'),
            ]);
            $this->db->table('crab_batch_headers_all')->insert($row);
            $out[] = ['id' => (int) $this->db->insertID(), 'startOffset' => $d['start']] + $row;
        }

        return $out;
    }

    /** Penerimaan & adjustment di gudang tambak, ambil mingguan ke gudang virtual batch, pakai harian dari gudang virtual. */
    private function stockFlow(array $items, array $active): void
    {
        $events = [];
        foreach (self::FEEDS as $code => [, , , $usage, $receipts]) {
            foreach ($receipts as [$offset, $kg, $price]) {
                $events[] = [$this->day($offset, '09:00'), 'RECEIPT', $code, $kg, ['unit_cost' => $price, 'remarks' => 'Penerimaan dari pemasok']];
            }
            foreach ([0, 7, 14] as $d) {
                $events[] = [$this->day($active['startOffset'] + $d, '05:30'), 'TRANSFER', $code, round($usage * 7, 6), []];
            }
            for ($d = 0; $d < self::ACTIVE_DAY; $d++) {
                $events[] = [$this->day($active['startOffset'] + $d, '06:30'), 'CRAB_FEED_USAGE', $code, -$usage, []];
            }
        }
        foreach (self::ADJUSTMENTS as [$offset, $code, $kg, $reason, $note]) {
            $events[] = [$this->day($offset, '16:00'), 'ADJUSTMENT', $code, $kg, ['reason_code' => $reason, 'remarks' => $note]];
        }
        usort($events, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        foreach ($events as [$at, $type, $code, $qty, $extra]) {
            $base = $this->tenant([
                'item_id' => $items[$code], 'uom_code' => 'KG', 'transaction_date' => $at, 'posted_by' => 'HENDRA', 'posted_date' => $at,
            ]);
            match ($type) {
                'RECEIPT', 'ADJUSTMENT' => $this->stock->post([
                    'warehouse_id' => self::WAREHOUSE, 'transaction_type' => $type, 'transaction_qty' => $qty,
                    'doc_num' => $this->seq->next(self::COMPANY, $type === 'RECEIPT' ? 'RCV' : 'ADJ', date: $at),
                ] + $extra + $base),
                'TRANSFER' => $this->stock->transfer(
                    ['transaction_type' => 'CRAB_STOCK_TRANSFER', 'doc_num' => $this->seq->next(self::COMPANY, 'TRF', date: $at),
                        'source_doc_type' => 'BATCH', 'source_doc_id' => $active['id']] + $base,
                    self::WAREHOUSE,
                    $active['virtual_warehouse_id'],
                    $qty,
                ),
                'CRAB_FEED_USAGE' => $this->stock->post([
                    'warehouse_id' => $active['virtual_warehouse_id'], 'transaction_type' => $type, 'transaction_qty' => $qty,
                    'source_doc_type' => 'BATCH', 'source_doc_id' => $active['id'], 'created_by' => 'RUDI', 'posted_by' => 'RUDI',
                ] + $base),
            };
        }
    }

    /**
     * Siklus batch berjalan: ~3% box produksi tidak ditebar, ~6% mati, sisanya tumbuh; 2 kepiting dipindah ke karantina.
     * Timbang sampel hari ke-7 & ke-14; sebagian entri dari web (device_id null, F-23).
     */
    private function cycles(array $active, array $racks, int $seedItem): void
    {
        $batchId = $active['id'];
        $workers = $this->workerByRack();
        $causes  = ['Molting gagal', 'Kualitas air', 'Stres pasca tebar', 'Tidak diketahui'];
        $quarantineBoxes = $racks['Karantina']['boxes'];
        $toQuarantine    = 2;
        $links = [];
        $status = [];

        foreach ($racks as $code => $rack) {
            foreach ($rack['boxes'] as $box) {
                $links[] = ['batch_header_id' => $batchId, 'apartment_id' => $box['id'], 'created_by' => 'HENDRA'];
                if ($code === 'Karantina') {
                    continue;
                }
                $roll = mt_rand(1, 100);
                if ($roll <= 3) {
                    continue; // box produksi yang belum ditebar
                }
                $worker   = $workers[$code];
                $web      = mt_rand(1, 100) <= 5;
                $by       = $web ? 'HENDRA' : $worker;
                $device   = $web ? null : 'HP-' . $worker;
                $dayIn    = mt_rand(0, 2);
                $startAt  = $this->day($active['startOffset'] + $dayIn, sprintf('%02d:%02d', mt_rand(7, 10), mt_rand(0, 59)));
                $dead     = $roll <= 9 ? mt_rand(max(3, $dayIn + 1), self::ACTIVE_DAY - 2) : null;
                $weight   = mt_rand(450, 750) / 10;
                $growth   = mt_rand(22, 30) / 10;
                $moveToK  = $dead === null && $code === 'C' && $toQuarantine > 0 && mt_rand(1, 100) <= 10;
                $current  = $moveToK ? array_shift($quarantineBoxes)['id'] : $box['id'];
                $deadAt   = $dead === null ? null : $this->day($active['startOffset'] + $dead, '07:15');

                $this->db->table('crab_cycles')->insert($this->tenant([
                    'batch_header_id' => $batchId, 'apartment_id' => $current, 'start_at' => $startAt, 'duration_days' => 30,
                    'expected_harvest_date' => date('Y-m-d', strtotime(substr($startAt, 0, 10) . ' +30 days')),
                    'cycle_status' => $dead === null ? 'GROWING' : 'DEAD', 'end_at' => $deadAt,
                ], $by));
                $cycleId = (int) $this->db->insertID();
                $cycleRef = $this->db->table('crab_cycles')->select('client_reference_id')->where('cycle_id', $cycleId)->get()->getRow()->client_reference_id;
                $offline = ['device_id' => $device, 'created_by' => $by, 'last_updated_by' => $by];

                $this->db->table('crab_stockings')->insert($this->tenant([
                    'stocking_num' => $this->seq->next(self::COMPANY, 'TBR', date: $startAt), 'cycle_id' => $cycleId,
                    'apartment_id' => $box['id'], 'batch_header_id' => $batchId, 'item_id' => $seedItem, 'initial_weight_g' => $weight,
                    'seed_grade' => mt_rand(1, 100) <= 85 ? 'FI' : 'BS', 'seed_source' => mt_rand(0, 1) ? 'Nelayan Juata' : 'Pengepul Tarakan',
                    'seed_unit_cost' => mt_rand(0, 1) ? 4500 : 5000, 'qr_scanned' => ! $web, 'posted_by' => $by, 'posted_date' => $startAt,
                    'client_reference_id' => $cycleRef, 'captured_at' => $startAt,
                ] + $offline, $by));

                foreach ([7, 14] as $d) {
                    if ($dayIn < $d && ($dead === null || $dead > $d) && $d < self::ACTIVE_DAY) {
                        $at = $this->day($active['startOffset'] + $d, sprintf('07:%02d', mt_rand(0, 59)));
                        $this->db->table('crab_weight_samples')->insert($this->tenant([
                            'cycle_id' => $cycleId, 'batch_header_id' => $batchId, 'weight_g' => round($weight + $growth * ($d - $dayIn), 1),
                            'cycle_client_ref' => $cycleRef, 'captured_at' => $at,
                        ] + $offline, $by));
                    }
                }

                if ($dead !== null) {
                    $this->db->table('crab_mortalities')->insert($this->tenant([
                        'cycle_id' => $cycleId, 'batch_header_id' => $batchId, 'apartment_id' => $box['id'], 'cause' => $causes[array_rand($causes)],
                        'disposal_method' => 'Dikubur', 'estimated_weight_g' => round($weight + $growth * ($dead - $dayIn), 1),
                        'cycle_client_ref' => $cycleRef, 'captured_at' => $deadAt,
                    ] + $offline, $by));
                }

                if ($moveToK) {
                    $toQuarantine--;
                    $this->db->table('crab_apartment_transfers')->insert($this->tenant([
                        'cycle_id' => $cycleId, 'from_apartment_id' => $box['id'], 'to_apartment_id' => $current, 'reason' => 'Capit lemas, diisolasi',
                        'cycle_client_ref' => $cycleRef, 'captured_at' => $this->day(-5, '08:10'),
                    ] + $offline, $by));
                    $status[$current] = 'QUARANTINE';
                } elseif ($dead === null) {
                    $status[$box['id']] = 'OCCUPIED';
                }
            }
        }

        $this->db->table('crab_batch_apartments')->insertBatch($links);
        foreach (['OCCUPIED', 'QUARANTINE'] as $s) {
            $ids = array_keys($status, $s, true);
            if ($ids !== []) {
                $this->db->table('crab_apartments')->whereIn('apartment_id', $ids)->update(['apartment_status' => $s]);
            }
        }
    }

    /** Cek air mingguan per rak; Rak C minggu ini DO rendah (di luar ambang → saran tindakan). */
    private function waterLogs(array $active): void
    {
        $rows = $this->db->table('crab_racks')->select('rack_id, rack_code')->where('company_id', self::COMPANY)->get()->getResultArray();
        foreach ([3, 10, 17] as $d) {
            foreach ($rows as $r) {
                $latest = $d === 17;
                $do     = $latest && $r['rack_code'] === 'C' ? 3.6 : mt_rand(44, 62) / 10;
                $at     = $this->day($active['startOffset'] + $d, '06:40');
                $by     = $latest && $r['rack_code'] === 'A' ? 'HENDRA' : 'ANDI';
                $this->db->table('crab_water_quality_logs')->insert($this->tenant([
                    'batch_header_id' => $active['id'], 'rack_id' => $r['rack_id'], 'temperature_c' => mt_rand(275, 300) / 10,
                    'salinity_ppt' => mt_rand(18, 26), 'dissolved_oxygen' => $do, 'ph' => mt_rand(76, 81) / 10,
                    'is_out_of_range' => $do < 4, 'action_advice' => $do < 4 ? 'Tambah aerasi dan cek ulang dalam 2 jam.' : null,
                    'iso_week' => date('o-\WW', strtotime($at)), 'captured_at' => $at, 'device_id' => $by === 'HENDRA' ? null : 'HP-ANDI',
                ], $by));
            }
        }
    }

    /** SOP default (PRD §8, F-20): foto wajib hanya filter, cleaning, kasih pakan. Dipakai juga crab:init-tambak. */
    public const TASK_TEMPLATES = [
        ['FILTER', 'Mengganti filter', 'FILTER', 'DAILY', '06:00', true, 'PER_RACK', null],
        ['CLEANING', 'Membersihkan box & saluran', 'CLEANING', 'DAILY', '06:30', true, 'PER_RACK', null],
        ['MORT_CHECK', 'Cek kepiting mati', 'MORTALITY_CHECK', 'DAILY', '07:00', false, 'PER_RACK', null],
        ['FEED_PREP', 'Menyiapkan pakan', 'FEED_PREP', 'DAILY', '05:45', false, 'CHECKLIST', ['Timbang pakan', 'Potong rucah', 'Campur vitamin']],
        ['FEEDING', 'Kasih pakan', 'FEEDING', 'DAILY', '06:15', true, 'PER_RACK', null],
        ['WATER_CHECK', 'Cek kualitas air', 'WATER_CHECK', 'WEEKLY', '06:40', false, 'PER_RACK', null],
        ['CLOSING', 'Penutupan harian', 'CLOSING', 'DAILY', '17:00', false, 'CHECKLIST', ['Pompa menyala', 'Gudang terkunci']],
    ];

    private function taskTemplates(): void
    {
        $rows = [];
        foreach (self::TASK_TEMPLATES as [$code, $title, $cat, $freq, $time, $photo, $scope, $list]) {
            $rows[] = $this->tenant([
                'template_code' => $code, 'title' => $title, 'category' => $cat, 'frequency' => $freq, 'due_time' => $time,
                'requires_photo' => $photo, 'subtask_scope' => $scope, 'checklist_items' => $list === null ? null : json_encode($list),
            ]);
        }
        $this->db->table('crab_task_templates')->insertBatch($rows);
    }

    private function costs(array $active): void
    {
        $rows = [
            ['UTILITY', 150000, 'Listrik pompa & aerator', 1],
            ['OPERATIONAL', 120000, 'Solar genset', 6],
            ['OPERATIONAL', 108000, 'Tali, es, dan perlengkapan kecil', 12],
        ];
        foreach ($rows as [$cat, $amount, $remarks, $d]) {
            $this->db->table('crab_cost_details')->insert($this->tenant([
                'batch_header_id' => $active['id'], 'cost_category' => $cat, 'estimated_amount' => $amount, 'actual_amount' => $amount,
                'cost_date' => $this->day($active['startOffset'] + $d), 'remarks' => $remarks,
            ]));
        }
    }
}
