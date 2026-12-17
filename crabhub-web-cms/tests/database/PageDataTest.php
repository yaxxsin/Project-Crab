<?php

use App\Database\Seeds\DevSeeder;
use App\Database\Seeds\FoundationSeeder;
use App\Libraries\MenuAccess;
use App\Services\Crab\PageData;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Fase 7: data halaman /crab/ajax/* dari DB seed (bentuk sama dengan stub frontend) dan isolasi per tambak (K-12).
 *
 * @internal
 */
final class PageDataTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $refresh     = true;
    protected $migrateOnce = true;
    protected $seedOnce    = true;
    protected $namespace   = null;
    protected $seed        = DevSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        MenuAccess::forget();
        $this->db->transBegin();
    }

    protected function tearDown(): void
    {
        if ($this->db->transDepth > 0) {
            $this->db->transRollback();
        }
        $this->db->resetTransStatus();
        parent::tearDown();
    }

    private function data(?string $batch = null, string $site = DevSeeder::SITE): PageData
    {
        return new PageData(DevSeeder::COMPANY, $site, $batch, $this->db);
    }

    public function testBatchesMapStatusActiveFirst(): void
    {
        $batches = $this->data()->batches();

        $this->assertSame(['berjalan', 'direncanakan', 'selesai'], array_column($batches, 'status'));
        $this->assertSame(['day' => 18, 'totalDays' => 30, 'apartments' => 360], array_intersect_key($batches[0], ['day' => 0, 'totalDays' => 0, 'apartments' => 0]));
        $this->assertGreaterThan(85, $batches[0]['sr']);
        $this->assertLessThan(100, $batches[0]['sr']);
        $this->assertSame([0, 360, null], [$batches[1]['day'], $batches[1]['apartments'], $batches[1]['sr']], 'rencana: target box, tanpa SR');
        $this->assertSame(30, $batches[2]['day']);
    }

    public function testApartmentsReflectActiveCycles(): void
    {
        $apts = $this->data()->apartments();
        $by   = array_count_values(array_column($apts, 'status'));

        $this->assertCount(360, $apts);
        $this->assertSame(2, $by['perlu cek'], 'kepiting di rak karantina');
        $this->assertSame((int) $this->db->query("SELECT count(*) AS n FROM crab_cycles WHERE cycle_status = 'GROWING'")->getRow()->n, 360 - $by['kosong']);

        $box = current(array_filter($apts, static fn (array $a): bool => $a['status'] === 'terisi'));
        $this->assertIsFloat($box['weightG']);
        $this->assertGreaterThanOrEqual(15, $box['day']);
        $this->assertSame('Hari ini 06.30', $box['lastFeed']);
        $this->assertSame('Hari ini', $box['lastWaterCheck']);

        $empty = current(array_filter($apts, static fn (array $a): bool => $a['status'] === 'kosong'));
        $this->assertSame([null, null, 0], [$empty['weightG'], $empty['day'], $empty['costIdr']]);
    }

    public function testAlertsForWaterOutOfRangeAndLowStock(): void
    {
        $alerts = $this->data()->alerts();
        $this->assertSame(['air-C'], array_column($alerts, 'id'), 'hanya DO Rak C di luar ambang pada seed');
        $this->assertSame('danger', $alerts[0]['level']);
        $this->assertStringContainsString('DO 3,6 mg/L', $alerts[0]['detail']);
        $this->assertNull($alerts[0]['apt']);

        $this->db->table('mtl_items_all')->where('item_code', 'PKN-KERANG')->update(['min_stock_qty' => 10]);
        $low = array_values(array_filter($this->data()->alerts(), static fn (array $a): bool => str_starts_with($a['id'], 'pakan-')));
        $this->assertCount(1, $low);
        $this->assertSame('Stok Kerang Halus menipis', $low[0]['title']);
    }

    public function testAlertWhenRunningBatchSurvivalBelowTarget(): void
    {
        $this->assertSame([], array_filter(array_column($this->data()->alerts(), 'id'), static fn (string $id): bool => str_starts_with($id, 'sr-')), 'SR seed > 90%');

        $this->db->query("UPDATE crab_cycles SET cycle_status = 'DEAD', end_at = now() WHERE cycle_id IN (
            SELECT c.cycle_id FROM crab_cycles c JOIN crab_batch_headers_all b USING (batch_header_id)
            WHERE b.document_status = 'ACTIVE' AND c.cycle_status = 'GROWING' LIMIT 40)");
        $batch = $this->data()->batches()[0];
        $sr    = array_values(array_filter($this->data()->alerts(), static fn (array $a): bool => $a['id'] === 'sr-' . $batch['id']));
        $this->assertLessThan(90, $batch['sr']);
        $this->assertCount(1, $sr);
        $this->assertSame('danger', $sr[0]['level']);
    }

    public function testFeedStockFromPhysicalWarehouse(): void
    {
        $feed = array_column($this->data()->feedStock(), null, 'name');
        $pelet = $feed['Pelet Kepiting Premium'];

        $this->assertCount(4, $feed);
        $this->assertIsString($pelet['id'], 'form penyesuaian membandingkan id sebagai string');
        $this->assertSame('kg', $pelet['unit']);
        $this->assertEqualsWithDelta(125 - 3 * 22.4 - 3 + 2, $pelet['stock'], 1e-6, 'terima − ambil ke gudang virtual ± adjustment');
        $this->assertEqualsWithDelta(3.2, $pelet['dailyUsage'], 1e-6);
        // Rata-rata tertimbang saat terima ke-2: sisa 74,6 kg @27.000 (100 − ambil 22,4 − adjustment 3) + 25 kg @29.000.
        $this->assertEquals(round((74.6 * 27000 + 25 * 29000) / 99.6), $pelet['price']);
    }

    public function testStockAdjustmentsComeFromLedger(): void
    {
        $adj = $this->data()->stockAdjustments();

        $this->assertCount(6, $adj);
        $this->assertMatchesRegularExpression('#^ADJ/\d{8}$#', $adj[0]['docNo']);
        $this->assertSame(['rusak', -1.5, 'Hendra Wijaya'], [$adj[0]['reason'], $adj[0]['qtyKg'], $adj[0]['by']], 'terbaru dulu');
        $this->assertSame('Karung bocor saat hujan', array_column($adj, 'note', 'reason')['lainnya']);
    }

    public function testManualEntriesMarkWebSource(): void
    {
        $entries = $this->data()->manualEntries();

        $this->assertCount(30, $entries);
        $this->assertSame([], array_diff(array_column($entries, 'type'), ['tebar', 'bobot', 'air', 'mortalitas']));
        $water = array_values(array_filter($entries, static fn (array $e): bool => $e['type'] === 'air' && $e['rack'] === 'A'));
        $this->assertSame(['web', 'Hendra Wijaya', 'Hari ini 06.40'], [$water[0]['source'], $water[0]['by'], $water[0]['time']]);
        $this->assertArrayNotHasKey('apt', $water[0]);

        $closed = $this->data()->batches()[2]['id'];
        $this->assertSame([], $this->data($closed)->manualEntries(), 'batch selesai pada seed tidak punya entri');
    }

    public function testWeightTrendAveragesSamplesPerBatchDay(): void
    {
        [$active, , $closed] = array_column($this->data()->batches(), 'id');
        $b = $this->db->query('SELECT batch_header_id, start_date FROM crab_batch_headers_all WHERE batch_num = ?', [$active])->getRow();
        $byDay = [];
        foreach ($this->db->query('SELECT weight_g, captured_at FROM crab_weight_samples WHERE batch_header_id = ?', [$b->batch_header_id])->getResult() as $w) {
            $byDay[(new DateTime($b->start_date))->diff(new DateTime(substr($w->captured_at, 0, 10)))->days + 1][] = (float) $w->weight_g;
        }
        ksort($byDay);
        $expected = array_map(static fn (int $day, array $g): array => [$day, round(array_sum($g) / count($g), 1)], array_keys($byDay), $byDay);

        $this->assertNotEmpty($expected, 'seed punya sampel bobot batch berjalan');
        $this->assertEqualsWithDelta($expected, $this->data()->weightTrend(), 0.051);
        $this->assertSame([], $this->data($closed)->weightTrend(), 'batch tanpa sampel');
    }

    /** Halaman Peran memakai DB yang sama dengan MenuAccess; isinya harus sama dengan kontrak stub. */
    public function testPeranMatchesStubContract(): void
    {
        $stub = json_decode(file_get_contents(SUPPORTPATH . 'peran.json'), true);
        $data = json_decode(json_encode(['responsibilities' => $this->data()->responsibilities(), 'menus' => $this->data()->menus()]), true);

        $this->assertSame($stub['menus'], $data['menus']);
        $this->assertSame(['id' => 'HENDRA', 'name' => 'Hendra Wijaya', 'email' => 'hendra@muarasari.id', 'active' => true], $data['responsibilities'][0]['users'][0], 'users untuk ganti peran & status');
        $names = array_map(static function (array $r): array {
            $r['users'] = array_column($r['users'], 'name');

            return $r;
        }, $data['responsibilities']);
        $this->assertSame($stub['responsibilities'], $names);
        $this->assertSame(FoundationSeeder::defaultRights(), array_column($data['responsibilities'], 'rights', 'id'));
    }

    public function testWorkersRacksAndFarm(): void
    {
        $d = $this->data();

        $this->assertSame([['Rudi Hartono', ['A']], ['Siti Aminah', ['B']], ['Andi Pratama', ['C']], ['Dewi Lestari', ['D']]],
            array_map(static fn (array $w): array => [$w['name'], $w['racks']], $d->workers()));
        $this->assertSame(['name' => 'Muara Sari', 'owner' => 'Hendra Wijaya', 'location' => 'Tarakan, Kalimantan Utara'], $d->farm());
        $this->assertSame(['A', 'B', 'C', 'D', 'Karantina'], array_column($d->racks(), 'code'));
        $this->assertTrue($d->racks()[4]['isQuarantine']);
    }

    /** K-12: akun tambak lain di perusahaan yang sama hanya melihat data tambaknya sendiri. */
    public function testOtherFarmSeesOnlyItsOwnData(): void
    {
        $site = ['company_id' => DevSeeder::COMPANY, 'site_id' => 'TAMBAK2'];
        $this->db->table('hr_organization_units')->insert($site + ['site_name' => 'Tambak Dua']);
        $this->db->table('hr_organization_io')->insert($site + ['warehouse_id' => 'T2-GUDANG', 'warehouse_name' => 'Gudang T2']);
        $this->db->table('crab_racks')->insert($site + ['rack_code' => 'A', 'rack_name' => 'Rak A']);
        $this->db->table('crab_apartments')->insert($site + ['rack_id' => $this->db->insertID(), 'apartment_code' => 'AP-9001']);
        $this->db->table('crab_batch_headers_all')->insert($site + ['batch_num' => 'CRB/26900001', 'batch_name' => 'Batch T2', 'warehouse_id' => 'T2-GUDANG']);
        $this->db->table('fnd_user')->insert(['user_id' => 'OWNER2', 'user_name' => 'Pemilik Dua', 'email_address' => 'dua@tambak2.id', 'user_password' => 'x']);
        $this->db->table('fnd_resp_groups')->insert(['user_id' => 'OWNER2', 'responsibility_id' => 'CRAB_OWNER']);
        $this->db->table('fnd_user_org')->insert($site + ['user_id' => 'OWNER2']);

        $json = json_decode($this->withSession(['user' => ['user_id' => 'OWNER2']])->get('/crab/ajax/rak')->getJSON(), true);
        $this->assertSame(['CRB/26900001'], array_column($json['batches'], 'id'));
        $this->assertSame(['AP-9001'], array_column($json['apartments'], 'code'));
        $this->assertSame([], $json['workers']);

        $mine = $this->data();
        $this->assertNotContains('AP-9001', array_column($mine->apartments(), 'code'));
        $this->assertNotContains('CRB/26900001', array_column($mine->batches(), 'id'));
        $this->assertNotContains('Pemilik Dua', array_merge(...array_column($mine->responsibilities(), 'users')));
    }

    public function testCatatanKeysFromDatabase(): void
    {
        $this->db->table('crab_sync_logs')->insert(['company_id' => DevSeeder::COMPANY, 'site_id' => DevSeeder::SITE, 'client_reference_id' => 'pd-c1', 'user_id' => 'RUDI',
            'endpoint' => '/api/mobile/crab/stocking', 'schema_version' => 1, 'payload' => '{"apartment_code":"A-001"}', 'captured_at' => date('Y-m-d H:i:s'),
            'sync_status' => 'CONFLICT', 'error_code' => 'APARTMENT_OCCUPIED', 'message' => 'Box A-001 sudah terisi.']);
        $d = $this->data();
        foreach (['conflicts', 'evidences', 'waterReports', 'harvestDrafts', 'batches'] as $k) {
            $this->assertTrue($d->has($k), $k);
        }
        $c = $d->get('conflicts')[0];
        $this->assertSame(['pd-c1', 'stocking', 'APARTMENT_OCCUPIED', 'Rudi'], [$c['client_reference_id'], $c['kind'], $c['error_code'], strtok($c['worker'], ' ')]);
        $this->assertSame(['apartment_code' => 'A-001'], $c['payload']);
        $this->assertSame([], $this->data(null, 'LAIN')->get('conflicts'), 'isolasi tambak');
        $this->assertSame(1, $d->pendingReviews());
    }
}
