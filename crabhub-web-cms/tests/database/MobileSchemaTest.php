<?php

use App\Database\Seeds\DevSeeder;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;

/**
 * Fase 10: tabel mobile (token perangkat, sinkron, tugas, foto, pakan harian, panen) — constraint idempotensi & keunikan ERD §5.
 *
 * @internal
 */
final class MobileSchemaTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $refresh     = true;
    protected $migrateOnce = true;
    protected $seedOnce    = true;
    protected $namespace   = null;
    protected $seed        = DevSeeder::class;

    private const T = ['company_id' => DevSeeder::COMPANY, 'site_id' => DevSeeder::SITE];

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
        $this->db->resetTransStatus();
        parent::tearDown();
    }

    private function scalar(string $sql, array $binds = []): mixed
    {
        return array_values($this->db->query($sql, $binds)->getRowArray() ?? [null])[0];
    }

    private function activeBatch(): int
    {
        return (int) $this->scalar("SELECT batch_header_id FROM crab_batch_headers_all WHERE document_status = 'ACTIVE'");
    }

    public function testTokenHashUnique(): void
    {
        $row = ['user_id' => 'RUDI', 'device_id' => 'D1', 'token_hash' => hash('sha256', 'x'), 'expires_at' => date('Y-m-d H:i:s', strtotime('+30 days'))];
        $this->db->table('fnd_user_tokens')->insert($row);
        $this->expectException(DatabaseException::class);
        $this->db->table('fnd_user_tokens')->insert(['device_id' => 'D2'] + $row);
    }

    public function testSyncLogClientRefUnique(): void
    {
        $row = self::T + ['client_reference_id' => 'ref-1', 'device_id' => 'D1', 'user_id' => 'RUDI', 'endpoint' => '/api/mobile/crab/stocking',
            'schema_version' => 1, 'payload' => '{}', 'captured_at' => date('Y-m-d H:i:s'), 'sync_status' => 'POSTED'];
        $this->db->table('crab_sync_logs')->insert($row);
        $this->expectException(DatabaseException::class);
        $this->db->table('crab_sync_logs')->insert($row);
    }

    public function testFeedingLineOnePerRackPerDay(): void
    {
        $this->db->table('crab_feeding_headers')->insert(self::T + ['feeding_num' => 'PKN-T1', 'batch_header_id' => $this->activeBatch(), 'feeding_date' => date('Y-m-d')]);
        $header = $this->db->insertID();
        $line   = self::T + ['feeding_header_id' => $header, 'rack_id' => $this->scalar("SELECT rack_id FROM crab_racks WHERE rack_code = 'A'"),
            'item_id' => $this->scalar("SELECT item_id FROM mtl_items_all WHERE item_category = 'FEED' ORDER BY item_id LIMIT 1"),
            'feed_qty' => 1.5, 'occupied_count' => 80, 'captured_at' => date('Y-m-d H:i:s')];
        $this->db->table('crab_feeding_lines')->insert($line + ['client_reference_id' => 'f-1']);
        $this->expectException(DatabaseException::class);
        $this->db->table('crab_feeding_lines')->insert($line + ['client_reference_id' => 'f-2']);
    }

    public function testTaskLineUniqueWithNullRack(): void
    {
        $this->db->table('crab_task_headers')->insert(self::T + ['batch_header_id' => $this->activeBatch(),
            'template_id' => $this->scalar("SELECT template_id FROM crab_task_templates WHERE template_code = 'CLOSING'"), 'due_date' => date('Y-m-d')]);
        $header = $this->db->insertID();
        $this->db->table('crab_task_lines')->insert(self::T + ['task_header_id' => $header, 'step_key' => 'Pompa menyala', 'client_reference_id' => 't-1']);
        $this->expectException(DatabaseException::class);
        $this->db->table('crab_task_lines')->insert(self::T + ['task_header_id' => $header, 'step_key' => 'Pompa menyala', 'client_reference_id' => 't-2']);
    }

    public function testHarvestLineOnePerCycle(): void
    {
        $this->db->table('crab_harvest_headers')->insert(self::T + ['harvest_num' => 'PNN-T1', 'batch_header_id' => $this->activeBatch(), 'harvest_date' => date('Y-m-d')]);
        $header = $this->db->insertID();
        $cycle  = $this->db->query("SELECT cycle_id, apartment_id FROM crab_cycles WHERE cycle_status = 'GROWING' LIMIT 1")->getRowArray();
        $line   = self::T + $cycle + ['harvest_header_id' => $header, 'weight_g' => 400, 'grade_code' => 'FI', 'captured_at' => date('Y-m-d H:i:s')];
        $this->db->table('crab_harvest_lines')->insert($line + ['line_num' => 1, 'client_reference_id' => 'h-1']);
        $this->expectException(DatabaseException::class);
        $this->db->table('crab_harvest_lines')->insert($line + ['line_num' => 2, 'client_reference_id' => 'h-2']);
    }

    public function testBatchSeedCostAndAppVersionSeeded(): void
    {
        $this->assertSame('3500.00', $this->scalar("SELECT seed_unit_cost FROM crab_batch_headers_all WHERE document_status = 'ACTIVE'"));
        $this->assertSame(1, (int) $this->scalar("SELECT min_build_number FROM fnd_mobile_app_versions WHERE platform = 'ANDROID'"));
    }
}
