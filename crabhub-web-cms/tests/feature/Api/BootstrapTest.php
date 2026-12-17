<?php

use App\Database\Seeds\DevSeeder;
use App\Libraries\MenuAccess;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Tests\Support\ApiTestTrait;

/**
 * Fase 12: snapshot offline (bootstrap), delta sejak cursor (changes), detail box hasil pindai.
 *
 * @internal
 */
final class BootstrapTest extends CIUnitTestCase
{
    use ApiTestTrait;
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

    private function otherSiteWorker(): void
    {
        $site = ['company_id' => DevSeeder::COMPANY, 'site_id' => 'TAMBAK2'];
        $this->db->table('hr_organization_units')->insert($site + ['site_name' => 'Tambak Dua']);
        $this->db->table('fnd_user')->insert(['user_id' => 'WORKER2', 'user_name' => 'Pekerja Dua', 'user_password' => 'x']);
        $this->db->table('fnd_resp_groups')->insert(['user_id' => 'WORKER2', 'responsibility_id' => 'CRAB_WORKER']);
        $this->db->table('fnd_user_org')->insert($site + ['user_id' => 'WORKER2']);
    }

    /** Semua baris master dianggap lama, supaya delta hanya berisi yang diubah tes. */
    private function ageMasters(): void
    {
        foreach (['crab_racks', 'crab_apartments', 'crab_batch_headers_all', 'crab_batch_apartments', 'crab_cycles', 'crab_task_templates', 'mtl_items_all', 'mtl_onhand_quantities', 'hr_organization_units', 'crab_rack_assignments'] as $t) {
            $this->db->query("UPDATE {$t} SET last_update_date = CURRENT_TIMESTAMP - interval '2 hours'");
        }
    }

    public function testBootstrapKeysAndCounts(): void
    {
        [$status, $json] = $this->api('get', 'bootstrap');
        $this->assertSame(200, $status);
        $d = $json['data'];
        $this->assertSame(['racks', 'apartments', 'batches', 'batch_apartments', 'cycles', 'task_templates', 'tasks', 'stock_virtual', 'items', 'water_thresholds', 'my_racks', 'sync_cursor'], array_keys($d));
        $this->assertCount(5, $d['racks']);
        $this->assertCount(360, $d['apartments']);
        $this->assertSame(['A'], $d['my_racks']);
        $this->assertSame(['ACTIVE'], array_values(array_unique(array_column($d['batches'], 'document_status'))));
        $this->assertNotEmpty($d['cycles']);
        $this->assertNotContains('DEAD', array_column($d['cycles'], 'cycle_status'));
        $this->assertSame(26.0, (float) $d['water_thresholds']['tempMin']);
        $this->assertNotEmpty($d['stock_virtual']);
        $this->assertSame(['FEED'], array_values(array_unique(array_column($d['items'], 'item_category'))));
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $d['sync_cursor']);
    }

    public function testChangesReturnsOnlyUpdated(): void
    {
        $this->ageMasters();
        $this->db->query("UPDATE crab_racks SET remarks = 'Diganti', last_update_date = CURRENT_TIMESTAMP WHERE rack_code = 'A'");
        [$status, $json] = $this->api('get', 'changes?since=' . rawurlencode(date('Y-m-d H:i:s', strtotime('-10 minutes'))));
        $this->assertSame(200, $status);
        $this->assertSame(['A'], array_column($json['data']['racks'], 'rack_code'));
        $this->assertSame([], $json['data']['apartments']);
    }

    public function testChangesSendsWholeDayAfterScheduleChange(): void
    {
        command('crab:generate-tasks --days 2');
        $tomorrow = date('Y-m-d', strtotime('+1 day'));
        $this->db->query("UPDATE crab_task_headers SET last_update_date = CURRENT_TIMESTAMP - interval '2 hours'");
        $old = array_map('intval', array_column($this->db->query('SELECT task_header_id FROM crab_task_headers WHERE due_date = ?', [$tomorrow])->getResultArray(), 'task_header_id'));
        $this->assertNotEmpty($old);
        $batch = $this->db->query("SELECT batch_num FROM crab_batch_headers_all WHERE document_status = 'ACTIVE'")->getRow()->batch_num;
        (new \App\Services\Crab\BatchService(['user_id' => 'HENDRA', 'company_id' => DevSeeder::COMPANY, 'site_id' => DevSeeder::SITE]))->schedule($batch, 30, '07:00', null, null);
        $this->db->query("UPDATE crab_task_headers SET last_update_date = CURRENT_TIMESTAMP - interval '2 hours' WHERE due_date = ? AND template_id = (SELECT template_id FROM crab_task_templates WHERE template_code = 'CLOSING')", [$tomorrow]);

        $tasks = $this->api('get', 'changes?since=' . rawurlencode(date('Y-m-d H:i:s', strtotime('-10 minutes'))))[1]['data']['tasks'];
        $day   = array_filter($tasks, static fn (array $t): bool => $t['due_date'] === $tomorrow);
        $ids   = array_map('intval', array_column($day, 'task_header_id'));
        $this->assertSame([], array_intersect($old, $ids), 'tugas lama yang dihapus tidak dikirim');
        $this->assertSame((int) $this->db->query('SELECT count(*) AS n FROM crab_task_headers WHERE due_date = ?', [$tomorrow])->getRow()->n, count($day), 'seluruh tugas hari itu dikirim, termasuk yang tidak berubah');
        $this->assertContains('07:00:00', array_column($day, 'due_time'));
    }

    public function testChangesIncludesDisabledRowsAndEndedCycles(): void
    {
        $this->ageMasters();
        $this->db->query("UPDATE crab_apartments SET enabled_flag = false, last_update_date = CURRENT_TIMESTAMP WHERE apartment_id = (SELECT min(apartment_id) FROM crab_apartments WHERE apartment_status = 'EMPTY')");
        $this->db->query("UPDATE crab_cycles SET cycle_status = 'DEAD', end_at = CURRENT_TIMESTAMP, last_update_date = CURRENT_TIMESTAMP WHERE cycle_id = (SELECT min(cycle_id) FROM crab_cycles WHERE cycle_status = 'GROWING')");
        [, $json] = $this->api('get', 'changes?since=' . rawurlencode(date('Y-m-d H:i:s', strtotime('-10 minutes'))));
        $this->assertSame([false], array_column($json['data']['apartments'], 'enabled_flag'));
        $this->assertSame(['DEAD'], array_column($json['data']['cycles'], 'cycle_status'));
    }

    public function testChangesNeedsValidSince(): void
    {
        $this->assertSame([422, 'VALIDATION'], [$this->api('get', 'changes?since=kemarin')[0], $this->api('get', 'changes')[1]['error_code']]);
    }

    public function testApartmentDetail(): void
    {
        $code             = $this->db->query("SELECT a.apartment_code FROM crab_apartments a JOIN crab_cycles c USING (apartment_id) WHERE c.cycle_status = 'GROWING' LIMIT 1")->getRow()->apartment_code;
        [$status, $json] = $this->api('get', 'apartment/' . strtolower($code));
        $this->assertSame(200, $status);
        $this->assertSame($code, $json['data']['apartment_code']);
        $this->assertSame('GROWING', $json['data']['cycle']['cycle_status']);
        $this->assertIsArray($json['data']['weights']);
        $this->assertLessThanOrEqual(5, count($json['data']['weights']));
    }

    public function testApartmentOtherSite404(): void
    {
        $this->otherSiteWorker();
        $code = $this->db->query('SELECT apartment_code FROM crab_apartments LIMIT 1')->getRow()->apartment_code;
        $this->assertSame([404, 'APARTMENT_NOT_FOUND'], [$this->api('get', 'apartment/' . $code, [], 'WORKER2')[0], $this->api('get', 'apartment/' . $code, [], 'WORKER2')[1]['error_code']]);
        [, $json] = $this->api('get', 'bootstrap', [], 'WORKER2');
        $this->assertSame([[], []], [$json['data']['racks'], $json['data']['apartments']]);
    }

    public function testBootstrapUnder2s(): void
    {
        $t = microtime(true);
        $this->api('get', 'bootstrap');
        $this->assertLessThan(2.0, microtime(true) - $t);
    }
}
