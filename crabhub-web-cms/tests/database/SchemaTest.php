<?php

use App\Database\Seeds\DevSeeder;
use App\Database\Seeds\FoundationSeeder;
use App\Services\AuditTrail;
use App\Services\Crab\DocSequenceService;
use App\Services\Crab\RuleException;
use App\Services\Crab\StockService;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;

/**
 * Skema Fase 5 di Postgres (DB crab_erp_test): constraint inti PRD §8 / ERD dan data contoh DevSeeder.
 * Migrasi + seed sekali per kelas; tiap tes berjalan dalam transaksi yang di-rollback.
 *
 * @internal
 */
final class SchemaTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $refresh     = true;
    protected $migrateOnce = true;
    protected $seedOnce    = true;
    protected $namespace   = null;
    protected $seed        = DevSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db->transBegin();
    }

    protected function tearDown(): void
    {
        if ($this->db->transDepth > 0) {
            $this->db->transRollback();
        }
        $this->db->resetTransStatus(); // transStrict: kegagalan yang disengaja jangan membatalkan transaksi tes berikutnya
        parent::tearDown();
    }

    private function scalar(string $sql, array $binds = []): mixed
    {
        return array_values($this->db->query($sql, $binds)->getRowArray())[0];
    }

    private function feed(): array
    {
        return $this->db->query("SELECT item_id FROM mtl_items_all WHERE item_code = 'PKN-PELET'")->getRowArray();
    }

    public function testDevSeedMatchesFrontendShape(): void
    {
        $this->assertSame(360, (int) $this->scalar('SELECT count(*) FROM crab_apartments'));
        $this->assertSame(6, (int) $this->scalar('SELECT count(*) FROM fnd_user'));
        $this->assertSame(1, (int) $this->scalar("SELECT count(*) FROM crab_batch_headers_all WHERE document_status = 'ACTIVE'"));

        $ratio = (float) $this->scalar(
            "SELECT avg(r.is_quarantine::int) FROM crab_batch_apartments ba
             JOIN crab_batch_headers_all b USING (batch_header_id) JOIN crab_apartments a USING (apartment_id) JOIN crab_racks r USING (rack_id)
             WHERE b.document_status = 'ACTIVE'",
        );
        $this->assertGreaterThanOrEqual(0.1, $ratio, 'karantina ≥ 10% box batch (F-18)');

        // Cache status box sama dengan siklus aktif.
        $this->assertSame(0, (int) $this->scalar(
            "SELECT count(*) FROM crab_apartments a WHERE (a.apartment_status IN ('OCCUPIED', 'QUARANTINE'))
             <> EXISTS (SELECT 1 FROM crab_cycles c WHERE c.apartment_id = a.apartment_id AND c.cycle_status IN ('GROWING', 'READY_HARVEST'))",
        ));
    }

    /** ERD §1: timestamp disimpan dalam zona waktu aplikasi; CURRENT_TIMESTAMP DB = date() PHP. */
    public function testDbSessionUsesAppTimezone(): void
    {
        $this->assertSame(config('App')->appTimezone, $this->scalar("SELECT current_setting('TimeZone')"));
        $this->assertSame(date('Y-m-d H:i'), substr((string) $this->scalar('SELECT LOCALTIMESTAMP(0)::text'), 0, 16));
    }

    public function testOneCrabPerBox(): void
    {
        $c = $this->db->query("SELECT * FROM crab_cycles WHERE cycle_status = 'GROWING' LIMIT 1")->getRowArray();
        unset($c['cycle_id'], $c['client_reference_id']);

        $this->expectException(DatabaseException::class);
        $this->db->table('crab_cycles')->insert($c);
    }

    public function testApartmentCodeNeverReusedWithinCompany(): void
    {
        $a = $this->db->query("SELECT * FROM crab_apartments WHERE apartment_code = 'AP-0001'")->getRowArray();
        unset($a['apartment_id']);
        $a['enabled_flag'] = false;

        $this->expectException(DatabaseException::class);
        $this->db->table('crab_apartments')->insert($a);
    }

    public function testStockCannotGoNegative(): void
    {
        $onhand = (float) $this->scalar("SELECT onhand_qty FROM mtl_onhand_quantities WHERE warehouse_id = 'MSR-GUDANG' AND item_id = ?", [$this->feed()['item_id']]);

        try {
            (new StockService($this->db))->post([
                'company_id' => DevSeeder::COMPANY, 'site_id' => DevSeeder::SITE, 'warehouse_id' => 'MSR-GUDANG', 'item_id' => $this->feed()['item_id'],
                'transaction_type' => 'ADJUSTMENT', 'reason_code' => 'rusak', 'transaction_qty' => -($onhand + 0.1), 'uom_code' => 'KG',
                'transaction_date' => date('Y-m-d H:i:s'),
            ]);
            $this->fail('stok minus harus ditolak');
        } catch (RuleException $e) {
            $this->assertSame('STOCK_INSUFFICIENT', $e->errorCode);
        }

        $this->expectException(DatabaseException::class);
        $this->db->query("UPDATE mtl_onhand_quantities SET onhand_qty = -1 WHERE warehouse_id = 'MSR-GUDANG'");
    }

    public function testReceiptUsesWeightedAverageCost(): void
    {
        $this->db->table('mtl_items_all')->insert(['company_id' => DevSeeder::COMPANY, 'item_code' => 'TES', 'item_name' => 'Pakan tes', 'item_category' => 'FEED', 'primary_uom_code' => 'KG']);
        $base = [
            'company_id' => DevSeeder::COMPANY, 'site_id' => DevSeeder::SITE, 'warehouse_id' => 'MSR-GUDANG', 'item_id' => (int) $this->db->insertID(),
            'transaction_type' => 'RECEIPT', 'uom_code' => 'KG', 'transaction_date' => date('Y-m-d H:i:s'),
        ];
        $stock = new StockService($this->db);
        $stock->post(['transaction_qty' => 10, 'unit_cost' => 1000] + $base);
        $stock->post(['transaction_qty' => 30, 'unit_cost' => 2000] + $base);
        $stock->post(['transaction_qty' => -5, 'transaction_type' => 'ADJUSTMENT', 'reason_code' => 'rusak'] + $base);

        $row = $this->db->query('SELECT onhand_qty, item_cost FROM mtl_onhand_quantities WHERE warehouse_id = ? AND item_id = ?', [$base['warehouse_id'], $base['item_id']])->getRowArray();
        $this->assertEqualsWithDelta(35, (float) $row['onhand_qty'], 1e-6);
        $this->assertEqualsWithDelta(1750, (float) $row['item_cost'], 1e-6, '(10×1000 + 30×2000) ÷ 40; keluar tidak mengubah harga');
        $this->assertEqualsWithDelta(-8750, (float) $this->scalar("SELECT total_cost FROM mtl_inventory_transactions WHERE item_id = ? AND transaction_type = 'ADJUSTMENT'", [$base['item_id']]), 0.01);
    }

    public function testSeededLedgerMatchesBalances(): void
    {
        $this->assertSame(0, (int) $this->scalar(
            'SELECT count(*) FROM mtl_onhand_quantities o
             WHERE o.onhand_qty <> (SELECT sum(t.transaction_qty) FROM mtl_inventory_transactions t
                                    WHERE t.company_id = o.company_id AND t.warehouse_id = o.warehouse_id AND t.item_id = o.item_id)',
        ));
    }

    public function testLedgerIsAppendOnly(): void
    {
        $this->expectException(DatabaseException::class);
        $this->db->query("UPDATE mtl_inventory_transactions SET remarks = 'ubah' WHERE transaction_type = 'RECEIPT'");
    }

    public function testAuditTrailIsAppendOnly(): void
    {
        AuditTrail::log('crab_racks', 1, 'UPDATE', ['remarks' => 'a'], ['remarks' => 'b'], ['user_id' => 'HENDRA', 'company_id' => DevSeeder::COMPANY]);
        $this->assertSame('{"remarks": "b"}', $this->scalar("SELECT new_values::text FROM xxt_audit_trail WHERE table_name = 'crab_racks'"));

        $this->expectException(DatabaseException::class);
        $this->db->query('DELETE FROM xxt_audit_trail');
    }

    public function testDocSequenceIsPerCodeAndYear(): void
    {
        $seq = new DocSequenceService($this->db);
        $a   = $seq->next(DevSeeder::COMPANY, 'TES', date: '2026-03-01');
        $b   = $seq->next(DevSeeder::COMPANY, 'TES', date: '2026-12-31');
        $c   = $seq->next(DevSeeder::COMPANY, 'TES', date: '2027-01-01');

        $this->assertSame(['TES/26000001', 'TES/26000002', 'TES/27000001'], [$a, $b, $c]);
    }

    public function testFoundationSeederKeepsOwnerEdits(): void
    {
        $where = ['responsibility_id' => 'CRAB_MANAGER', 'menu_id' => 'beranda'];
        $this->db->table('fnd_resp_role')->where($where)->update(['flag_delete' => false]);
        $count = (int) $this->scalar('SELECT count(*) FROM fnd_resp_role');

        $this->seed(FoundationSeeder::class);

        $this->assertSame($count, (int) $this->scalar('SELECT count(*) FROM fnd_resp_role'));
        $this->assertSame('f', $this->db->table('fnd_resp_role')->where($where)->get()->getRow()->flag_delete);
    }

    /** Fase 6 memindahkan MenuAccess ke fnd_resp_role: hak bawaan harus sama dengan matriks yang dipakai sekarang. */
    public function testDefaultRightsMatchCurrentMenuAccessMatrix(): void
    {
        $stub = json_decode(file_get_contents(APPPATH . 'Data/stub/page-peran.json'), true);

        $this->assertSame(array_column($stub['responsibilities'], 'rights', 'id'), FoundationSeeder::defaultRights());
        $this->assertSame(array_column($stub['menus'], 'id'), array_keys(FoundationSeeder::MENUS));
    }
}
