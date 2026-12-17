<?php

use App\Database\Seeds\DevSeeder;
use App\Libraries\MenuAccess;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Tests\Support\ApiTestTrait;

/**
 * Fase 15: ambil pakan gudang tambak → gudang virtual batch (F-16) dan pemberian pakan harian per rak (F-17).
 *
 * @internal
 */
final class FeedTest extends CIUnitTestCase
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

    private function onhand(string $warehouse): float
    {
        return (float) $this->scalar('SELECT onhand_qty FROM mtl_onhand_quantities WHERE warehouse_id = ? AND item_id = ?', [$warehouse, $this->item]);
    }

    private function send(string $endpoint, string $ref, array $payload, string $user = 'RUDI'): array
    {
        return $this->api('post', $endpoint, ['client_reference_id' => $ref, 'schema_version' => 1, 'captured_at' => date('Y-m-d H:i:s'), 'payload' => $payload], $user);
    }

    private function take(string $ref, float $qty): array
    {
        return $this->send('stock-transfer', $ref, ['batch_header_id' => $this->batch['batch_header_id'], 'lines' => [['item_id' => $this->item, 'qty' => $qty]]]);
    }

    private function feed(string $ref, float $qty, string $rack = 'A', string $user = 'RUDI'): array
    {
        return $this->send('feeding', $ref, ['batch_header_id' => $this->batch['batch_header_id'], 'rack_code' => $rack, 'item_id' => $this->item, 'qty_kg' => $qty], $user);
    }

    public function testTakeFeedMovesStock(): void
    {
        $farm = $this->onhand(DevSeeder::WAREHOUSE);
        $vb   = $this->onhand($this->batch['virtual_warehouse_id']);
        [$status, $json] = $this->take('tf-1', 2.5);
        $this->assertSame([200, 'POSTED'], [$status, $json['data']['sync_status']]);
        $this->assertEqualsWithDelta($farm - 2.5, $this->onhand(DevSeeder::WAREHOUSE), 0.0001);
        $this->assertEqualsWithDelta($vb + 2.5, $this->onhand($this->batch['virtual_warehouse_id']), 0.0001);
        $line = $this->db->query('SELECT l.source_available_qty, l.unit_cost FROM crab_stock_transfer_lines l JOIN crab_stock_transfer_headers h USING (transfer_header_id) WHERE h.client_reference_id = ?', ['tf-1'])->getRowArray();
        $this->assertEqualsWithDelta($farm, (float) $line['source_available_qty'], 0.0001);
        $this->assertGreaterThan(0, (float) $line['unit_cost']);
        $this->assertSame(2, (int) $this->scalar("SELECT count(*) FROM mtl_inventory_transactions t JOIN crab_stock_transfer_headers h ON t.doc_num = h.transfer_num WHERE h.client_reference_id = 'tf-1'"));
    }

    public function testTakeFeedInsufficientConflict(): void
    {
        $farm            = $this->onhand(DevSeeder::WAREHOUSE);
        $depth           = $this->db->transDepth;
        [$status, $json] = $this->take('tf-2', $farm + 1);
        $this->assertSame($depth, $this->db->transDepth, 'konflik stok tidak boleh meninggalkan transaksi terbuka (item berikutnya tak ter-commit)');
        $this->assertSame([409, 'STOCK_INSUFFICIENT', 'CONFLICT'], [$status, $json['error_code'], $json['data']['sync_status']]);
        $this->assertEqualsWithDelta($farm, $this->onhand(DevSeeder::WAREHOUSE), 0.0001);
        $this->assertSame('CONFLICT', $this->scalar("SELECT sync_status FROM crab_sync_logs WHERE client_reference_id = 'tf-2'"));
        $this->assertSame(0, (int) $this->scalar("SELECT count(*) FROM crab_stock_transfer_headers WHERE client_reference_id = 'tf-2'"));
    }

    public function testFeedPostsUsageAtAverageCost(): void
    {
        $vwh  = $this->batch['virtual_warehouse_id'];
        $cost = (float) $this->scalar('SELECT item_cost FROM mtl_onhand_quantities WHERE warehouse_id = ? AND item_id = ?', [$vwh, $this->item]);
        $vb   = $this->onhand($vwh);
        [$status, $json] = $this->feed('fd-1', 0.8);
        $this->assertSame([200, 'POSTED'], [$status, $json['data']['sync_status']]);
        $this->assertEqualsWithDelta($vb - 0.8, $this->onhand($vwh), 0.0001);
        $l = $this->db->query("SELECT l.unit_cost, l.occupied_count, t.transaction_type, t.transaction_qty FROM crab_feeding_lines l JOIN mtl_inventory_transactions t ON t.transaction_id = l.inventory_transaction_id WHERE l.client_reference_id = 'fd-1'")->getRowArray();
        $this->assertEqualsWithDelta($cost, (float) $l['unit_cost'], 0.0001);
        $this->assertSame(['CRAB_FEED_USAGE', -0.8], [$l['transaction_type'], (float) $l['transaction_qty']]);
        $occupied = (int) $this->scalar("SELECT count(*) FROM crab_cycles c JOIN crab_apartments a USING (apartment_id) JOIN crab_racks r USING (rack_id) WHERE r.rack_code = 'A' AND c.cycle_status IN ('GROWING','READY_HARVEST')");
        $this->assertSame($occupied, (int) $l['occupied_count']);
    }

    public function testFeedWithoutVirtualStockConflict(): void
    {
        [$status, $json] = $this->feed('fd-2', $this->onhand($this->batch['virtual_warehouse_id']) + 1);
        $this->assertSame([409, 'STOCK_INSUFFICIENT', 'CONFLICT'], [$status, $json['error_code'], $json['data']['sync_status']]);
    }

    public function testSecondFeedSameRackDayConflict(): void
    {
        $this->feed('fd-3', 0.5);
        [$status, $json] = $this->feed('fd-4', 0.5, 'A', 'SITI');
        $this->assertSame([409, 'FEEDING_DUPLICATE', 'CONFLICT'], [$status, $json['error_code'], $json['data']['sync_status']]);
        $this->assertSame(1, (int) $this->scalar("SELECT count(*) FROM crab_feeding_lines l JOIN crab_racks r USING (rack_id) WHERE r.rack_code = 'A'"));
        $this->assertSame(200, $this->feed('fd-5', 0.5, 'B')[0], 'rak lain hari yang sama boleh');
    }

    public function testFeedOtherSiteRack404(): void
    {
        $this->assertSame([404, 'RACK_NOT_FOUND'], [$this->feed('fd-6', 0.5, 'ZZ')[0], $this->feed('fd-7', 0.5, 'ZZ')[1]['error_code']]);
        $this->assertSame(404, $this->send('feeding', 'fd-8', ['batch_header_id' => 999999, 'rack_code' => 'A', 'item_id' => $this->item, 'qty_kg' => 1])[0]);
    }

    public function testFeedQtyMustBePositive(): void
    {
        [$status, $json] = $this->feed('fd-9', 0);
        $this->assertSame([422, 'VALIDATION'], [$status, $json['error_code']]);
        $this->assertSame(422, $this->take('tf-3', -1)[0]);
        $this->assertSame(422, $this->send('stock-transfer', 'tf-4', ['batch_header_id' => $this->batch['batch_header_id'], 'lines' => []])[0]);
    }
}
