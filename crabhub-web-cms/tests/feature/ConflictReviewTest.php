<?php

use App\Database\Seeds\DevSeeder;
use App\Libraries\MenuAccess;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Tests\Support\ApiTestTrait;

/**
 * Fase 20: Catatan web nyata — tinjau bentrok sync (LLD §6.6), laporan air, posting panen (F-25).
 *
 * @internal
 */
final class ConflictReviewTest extends CIUnitTestCase
{
    use ApiTestTrait;
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $refresh     = true;
    protected $migrateOnce = true;
    protected $seedOnce    = true;
    protected $namespace   = null;
    protected $seed        = DevSeeder::class;

    private array $batch;
    private int $item;

    protected function setUp(): void
    {
        parent::setUp();
        MenuAccess::forget();
        $filters = config('Filters'); // token CSRF diuji di WebAuthTest
        unset($filters->globals['before']['csrf']);
        $this->db->transBegin();
        $this->batch = $this->db->query("SELECT batch_header_id, virtual_warehouse_id FROM crab_batch_headers_all WHERE document_status = 'ACTIVE'")->getRowArray();
        $this->item  = (int) $this->scalar("SELECT item_id FROM mtl_items_all WHERE item_category = 'FEED' ORDER BY item_id LIMIT 1");
    }

    protected function tearDown(): void
    {
        if ($this->db->transDepth > 0) {
            $this->db->transRollback();
        }
        $this->db->resetTransStatus();
        parent::tearDown();
    }

    private function scalar(string $sql, array $binds = []): mixed
    {
        return array_values($this->db->query($sql, $binds)->getRowArray() ?? [null])[0];
    }

    private function web(string $method, string $path, array $body = [], string $user = 'HENDRA'): array
    {
        $r = $this->withSession(['user' => ['user_id' => $user]])->withBodyFormat('json')->call($method, '/crab/ajax/' . $path, $body);

        return [$r->response()->getStatusCode(), json_decode($r->getJSON() ?: '[]', true) ?? []];
    }

    private function send(string $endpoint, string $ref, array $payload, string $user = 'RUDI'): array
    {
        return $this->api('post', $endpoint, ['client_reference_id' => $ref, 'schema_version' => 1, 'captured_at' => date('Y-m-d H:i:s'), 'payload' => $payload], $user);
    }

    private function logId(string $ref): int
    {
        return (int) $this->scalar('SELECT sync_log_id FROM crab_sync_logs WHERE client_reference_id = ?', [$ref]);
    }

    private function resolve(string $ref, string $action, string $note = '', string $user = 'HENDRA'): array
    {
        return $this->web('patch', 'catatan/tinjau/' . $this->logId($ref), ['action' => $action, 'note' => $note], $user);
    }

    private function filledBox(): string
    {
        return $this->scalar("SELECT a.apartment_code FROM crab_apartments a JOIN crab_cycles c USING (apartment_id) JOIN crab_racks r USING (rack_id) WHERE c.cycle_status = 'GROWING' AND NOT r.is_quarantine ORDER BY a.apartment_code LIMIT 1");
    }

    private function onhand(): float
    {
        return (float) $this->scalar('SELECT onhand_qty FROM mtl_onhand_quantities WHERE warehouse_id = ? AND item_id = ?', [$this->batch['virtual_warehouse_id'], $this->item]);
    }

    private function feed(string $ref, float $qty): array
    {
        return $this->send('feeding', $ref, ['batch_header_id' => $this->batch['batch_header_id'], 'rack_code' => 'A', 'item_id' => $this->item, 'qty_kg' => $qty]);
    }

    public function testAcceptOccupiedStillBlockedWhileBoxFull(): void
    {
        $this->send('stocking', 'cr-1', ['apartment_code' => $this->filledBox(), 'initial_weight_g' => 110]);
        [$status, $json] = $this->resolve('cr-1', 'ACCEPT');
        $this->assertSame([409, 'APARTMENT_OCCUPIED'], [$status, $json['error_code']]);
        $this->assertNull($this->scalar("SELECT resolution FROM crab_sync_logs WHERE client_reference_id = 'cr-1'"));
    }

    public function testAcceptAfterBoxEmptied(): void
    {
        $code = $this->filledBox();
        $this->send('stocking', 'cr-2', ['apartment_code' => $code, 'initial_weight_g' => 110]);
        $this->send('mortality', 'cr-2m', ['apartment_code' => $code, 'cause' => 'Penyakit']);
        [$status] = $this->resolve('cr-2', 'ACCEPT', 'Box sudah kosong');
        $this->assertSame(200, $status);
        $log = $this->db->query("SELECT resolution, resolved_by, target_id, target_table FROM crab_sync_logs WHERE client_reference_id = 'cr-2'")->getRowArray();
        $this->assertSame(['ACCEPTED', 'HENDRA', 'crab_stockings'], [$log['resolution'], $log['resolved_by'], $log['target_table']]);
        $this->assertSame('cr-2', $this->scalar('SELECT client_reference_id FROM crab_stockings WHERE stocking_id = ?', [$log['target_id']]));
        $this->assertSame('RUDI', $this->scalar('SELECT posted_by FROM crab_stockings WHERE stocking_id = ?', [$log['target_id']]), 'tercatat atas nama pekerja');
        $this->assertSame(409, $this->resolve('cr-2', 'ACCEPT')[0], 'sudah diputuskan');
        $this->assertSame('DUPLICATE', $this->send('stocking', 'cr-2', ['apartment_code' => $code, 'initial_weight_g' => 110])[1]['data']['sync_status'], 'HP mengirim ulang');
    }

    public function testFeedingDuplicateAcceptReplaces(): void
    {
        $before = $this->onhand();
        $this->feed('fd-a', 0.5);
        $this->assertSame('CONFLICT', $this->feed('fd-b', 0.8)[1]['data']['sync_status']);
        $this->assertSame(200, $this->resolve('fd-b', 'ACCEPT')[0]);
        $this->assertEqualsWithDelta($before - 0.8, $this->onhand(), 0.0001);
        $this->assertSame([['client_reference_id' => 'fd-a', 'line_status' => 'REVERSED'], ['client_reference_id' => 'fd-b', 'line_status' => 'POSTED']],
            $this->db->query("SELECT client_reference_id, line_status FROM crab_feeding_lines WHERE client_reference_id IN ('fd-a', 'fd-b') ORDER BY feeding_line_id")->getResultArray());
        $this->assertSame(1, (int) $this->scalar("SELECT count(*) FROM mtl_inventory_transactions WHERE transaction_type = 'REVERSAL' AND warehouse_id = ?", [$this->batch['virtual_warehouse_id']]));
    }

    public function testFeedingDuplicateMerge(): void
    {
        $before = $this->onhand();
        $this->feed('fd-c', 0.5);
        $this->feed('fd-d', 0.8);
        $this->assertSame(200, $this->resolve('fd-d', 'MERGE')[0]);
        $this->assertEqualsWithDelta($before - 1.3, $this->onhand(), 0.0001);
        $this->assertEqualsWithDelta(1.3, (float) $this->scalar("SELECT feed_qty FROM crab_feeding_lines WHERE client_reference_id = 'fd-d' AND line_status = 'POSTED'"), 0.0001);
        $this->assertSame('MERGED', $this->scalar("SELECT resolution FROM crab_sync_logs WHERE client_reference_id = 'fd-d'"));
    }

    public function testMergeNotAllowedForStocking(): void
    {
        $this->send('stocking', 'cr-3', ['apartment_code' => $this->filledBox(), 'initial_weight_g' => 110]);
        $this->assertSame([422, 'MERGE_NOT_ALLOWED'], [$this->resolve('cr-3', 'MERGE')[0], $this->resolve('cr-3', 'MERGE')[1]['error_code']]);
        $this->assertSame(422, $this->resolve('cr-3', 'DELETE')[0]);
    }

    public function testRejectNeedsNote(): void
    {
        $code = $this->filledBox();
        $this->send('stocking', 'cr-4', ['apartment_code' => $code, 'initial_weight_g' => 110]);
        $this->assertSame(422, $this->resolve('cr-4', 'REJECT', 'no')[0]);
        $this->assertSame(200, $this->resolve('cr-4', 'REJECT', 'Box salah pindai')[0]);
        $this->assertSame(['REJECTED', 'Box salah pindai'], array_values($this->db->query("SELECT resolution, resolution_note FROM crab_sync_logs WHERE client_reference_id = 'cr-4'")->getRowArray()));
        $this->assertSame(['FAILED', 'REJECTED'], [$this->send('stocking', 'cr-4', ['apartment_code' => $code, 'initial_weight_g' => 110])[1]['data']['sync_status'], 'REJECTED']);
        $this->assertGreaterThan(0, (int) $this->scalar("SELECT count(*) FROM xxt_audit_trail WHERE table_name = 'crab_sync_logs'"));
    }

    public function testStockInsufficientAcceptAfterPickup(): void
    {
        $need = $this->onhand() + 2;
        $this->feed('fd-e', $need);
        $this->assertSame(409, $this->resolve('fd-e', 'ACCEPT')[0]);
        $this->send('stock-transfer', 'tf-e', ['batch_header_id' => $this->batch['batch_header_id'], 'lines' => [['item_id' => $this->item, 'qty' => 3]]]);
        $this->assertSame(200, $this->resolve('fd-e', 'ACCEPT')[0]);
    }

    public function testResolvedLogHiddenFromBadge(): void
    {
        $this->send('stocking', 'cr-5', ['apartment_code' => $this->filledBox(), 'initial_weight_g' => 110]);
        $badge = fn (): int => json_decode($this->withSession(['user' => ['user_id' => 'HENDRA']])->call('get', '/crab/ajax/shell')->getJSON(), true)['pendingReviews'];
        $this->assertSame(1, $badge());
        $this->assertSame(['cr-5'], array_column($this->web('get', 'catatan')[1]['conflicts'], 'client_reference_id'));
        $this->resolve('cr-5', 'REJECT', 'Duplikat dari HP');
        $this->assertSame(0, $badge());
    }

    public function testManagerCanResolveWorkerCannot(): void
    {
        $this->send('stocking', 'cr-6', ['apartment_code' => $this->filledBox(), 'initial_weight_g' => 110]);
        $this->assertSame(302, $this->resolve('cr-6', 'REJECT', 'Pekerja coba', 'RUDI')[0], 'pekerja tidak punya akses web');
        $this->db->table('fnd_resp_role')->where(['responsibility_id' => 'CRAB_MANAGER', 'menu_id' => 'catatan', 'sub_menu_id' => 'tinjau'])->update(['flag_edit' => false]);
        MenuAccess::forget();
        $this->assertSame(403, $this->resolve('cr-6', 'REJECT', 'Tanpa hak ubah', 'NADIA')[0]);
        $this->db->table('fnd_resp_role')->where(['responsibility_id' => 'CRAB_MANAGER', 'menu_id' => 'catatan', 'sub_menu_id' => 'tinjau'])->update(['flag_edit' => true]);
        MenuAccess::forget();
        $this->assertSame(200, $this->resolve('cr-6', 'REJECT', 'Manajer menolak', 'NADIA')[0]);
    }

    public function testOtherSiteCannotResolve(): void
    {
        $this->send('stocking', 'cr-7', ['apartment_code' => $this->filledBox(), 'initial_weight_g' => 110]);
        $site = ['company_id' => DevSeeder::COMPANY, 'site_id' => 'TAMBAK2'];
        $this->db->table('hr_organization_units')->insert($site + ['site_name' => 'Tambak Dua']);
        $this->db->table('fnd_user')->insert(['user_id' => 'OWNER2', 'user_name' => 'Owner Dua', 'user_password' => 'x']);
        $this->db->table('fnd_resp_groups')->insert(['user_id' => 'OWNER2', 'responsibility_id' => 'CRAB_OWNER']);
        $this->db->table('fnd_user_org')->insert($site + ['user_id' => 'OWNER2']);
        [$status, $json] = $this->resolve('cr-7', 'REJECT', 'Bukan tambak saya', 'OWNER2');
        $this->assertSame([404, 'CONFLICT_NOT_FOUND'], [$status, $json['error_code']]);
    }

    public function testWaterReportStatus(): void
    {
        $this->send('water-report', 'wr-x', ['rack_code' => 'B', 'issue' => 'Air keruh']);
        $id = (int) $this->scalar("SELECT water_report_id FROM crab_water_reports WHERE client_reference_id = 'wr-x'");
        $this->assertSame(200, $this->web('patch', "catatan/laporan-air/{$id}", ['status' => 'ACKNOWLEDGED'])[0]);
        $this->assertSame(['ACKNOWLEDGED', 'HENDRA'], array_values($this->db->query('SELECT report_status, acknowledged_by FROM crab_water_reports WHERE water_report_id = ?', [$id])->getRowArray()));
        $this->assertSame(422, $this->web('patch', "catatan/laporan-air/{$id}", ['status' => 'OPEN'])[0]);
        $this->assertSame(200, $this->web('patch', "catatan/laporan-air/{$id}", ['status' => 'RESOLVED'])[0]);
    }

    public function testHarvestPostLocksDocument(): void
    {
        $boxes = array_column($this->db->query("SELECT a.apartment_code FROM crab_apartments a JOIN crab_cycles c USING (apartment_id) WHERE c.cycle_status = 'GROWING' ORDER BY a.apartment_code LIMIT 2")->getResultArray(), 'apartment_code');
        $this->send('harvest', 'hv-1', ['apartment_code' => $boxes[0], 'weight_g' => 400, 'grade_code' => 'FI']);
        $this->send('harvest', 'hv-2', ['apartment_code' => $boxes[1], 'weight_g' => 300, 'grade_code' => 'BS']);
        $id = (int) $this->scalar("SELECT harvest_header_id FROM crab_harvest_lines WHERE client_reference_id = 'hv-1'");
        $this->assertSame([$id], array_column($this->web('get', 'catatan')[1]['harvestDrafts'], 'id'));
        $this->assertSame(422, $this->web('patch', "catatan/panen/{$id}", ['prices' => ['FI' => 120000, 'BS' => 90000]])[0], 'pembeli wajib');
        $this->assertSame(422, $this->web('patch', "catatan/panen/{$id}", ['customer' => 'Toko Laut', 'prices' => ['FI' => 120000]])[0], 'harga tiap grade wajib');
        [$status] = $this->web('patch', "catatan/panen/{$id}", ['customer' => 'Toko Laut', 'driver' => 'Pak Ujang', 'vehicle' => 'B 1234 CD', 'prices' => ['FI' => 120000, 'BS' => 90000]]);
        $this->assertSame(200, $status);
        $this->assertSame(['POSTED', '2', '0.700', '75000.00', 'Toko Laut'], array_values($this->db->query('SELECT document_status, total_qty::text, total_weight_kg::text, total_amount::text, customer_name FROM crab_harvest_headers WHERE harvest_header_id = ?', [$id])->getRowArray()));
        $this->assertSame('48000.00', $this->scalar("SELECT line_amount::text FROM crab_harvest_lines WHERE client_reference_id = 'hv-1'"));
        $this->assertSame([409, 'DOCUMENT_POSTED'], [$this->web('patch', "catatan/panen/{$id}", ['customer' => 'X', 'prices' => ['FI' => 1, 'BS' => 1]])[0], 'DOCUMENT_POSTED']);
    }
}
