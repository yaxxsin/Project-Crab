<?php

use App\Database\Seeds\DevSeeder;
use App\Libraries\MenuAccess;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Tests\Support\ApiTestTrait;

/**
 * Fase 13: tebar dari HP (F-14) lewat endpoint tunggal & offline-sync — aturan sama dengan input manual web.
 *
 * @internal
 */
final class StockingTest extends CIUnitTestCase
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

    private function scalar(string $sql, array $binds = []): mixed
    {
        return array_values($this->db->query($sql, $binds)->getRowArray() ?? [null])[0];
    }

    /** Box produksi batch berjalan: kosong atau terisi. */
    private function box(bool $filled): string
    {
        return $this->scalar(
            "SELECT a.apartment_code FROM crab_apartments a JOIN crab_racks r USING (rack_id)
             JOIN crab_batch_apartments ba USING (apartment_id) JOIN crab_batch_headers_all b USING (batch_header_id)
             WHERE b.document_status = 'ACTIVE' AND NOT r.is_quarantine AND a.enabled_flag
               AND " . ($filled ? '' : 'NOT ') . "EXISTS (SELECT 1 FROM crab_cycles c WHERE c.apartment_id = a.apartment_id AND c.cycle_status IN ('GROWING', 'READY_HARVEST'))
             ORDER BY a.apartment_code LIMIT 1",
        );
    }

    private function stocking(string $ref, array $payload, ?string $user = 'RUDI'): array
    {
        return $this->api('post', 'stocking', ['client_reference_id' => $ref, 'schema_version' => 1, 'captured_at' => date('Y-m-d H:i:s'),
            'payload' => $payload + ['initial_weight_g' => 120.5, 'seed_grade' => 'FI', 'seed_source' => 'Pengepul Muara']], $user);
    }

    public function testStockingPosts(): void
    {
        $code            = $this->box(false);
        [$status, $json] = $this->stocking('st-1', ['apartment_code' => $code]);
        $this->assertSame([200, 'POSTED'], [$status, $json['data']['sync_status']]);
        $c = $this->db->query('SELECT c.*, s.seed_unit_cost, s.seed_grade, s.device_id, s.client_reference_id AS sref FROM crab_cycles c JOIN crab_stockings s USING (cycle_id) WHERE c.client_reference_id = ?', ['st-1'])->getRowArray();
        $this->assertSame(['GROWING', '3500.00', 'FI', 'TEST-DEVICE', 'st-1'], [$c['cycle_status'], $c['seed_unit_cost'], $c['seed_grade'], $c['device_id'], $c['sref']]);
        $this->assertSame(date('Y-m-d', strtotime('+30 days')), $c['expected_harvest_date']);
        $this->assertSame((int) $c['cycle_id'] > 0, $json['data']['target_id'] > 0);
        $this->assertSame('OCCUPIED', $this->scalar('SELECT apartment_status FROM crab_apartments WHERE apartment_code = ?', [$code]));
        $this->assertSame([200, 'DUPLICATE'], [$this->stocking('st-1', ['apartment_code' => $code])[0], $this->stocking('st-1', ['apartment_code' => $code])[1]['data']['sync_status']]);
    }

    public function testBatchWithoutSeedPriceUsesZero(): void
    {
        $this->db->query("UPDATE crab_batch_headers_all SET seed_unit_cost = NULL WHERE document_status = 'ACTIVE'");
        $this->stocking('st-0', ['apartment_code' => $this->box(false)]);
        $this->assertSame('0.00', $this->scalar("SELECT seed_unit_cost FROM crab_stockings WHERE client_reference_id = 'st-0'"));
    }

    public function testOccupiedIsConflictAndLogged(): void
    {
        $code            = $this->box(true);
        $before          = (int) $this->scalar('SELECT count(*) FROM crab_cycles');
        [$status, $json] = $this->stocking('st-2', ['apartment_code' => $code]);
        $this->assertSame([409, 'APARTMENT_OCCUPIED', 'CONFLICT'], [$status, $json['error_code'], $json['data']['sync_status']]);
        $log = $this->db->query("SELECT sync_status, error_code, payload FROM crab_sync_logs WHERE client_reference_id = 'st-2'")->getRowArray();
        $this->assertSame(['CONFLICT', 'APARTMENT_OCCUPIED', $code], [$log['sync_status'], $log['error_code'], json_decode($log['payload'], true)['apartment_code']]);
        $this->assertSame($before, (int) $this->scalar('SELECT count(*) FROM crab_cycles'));
    }

    public function testQuarantineBoxFailed(): void
    {
        $code = $this->scalar('SELECT a.apartment_code FROM crab_apartments a JOIN crab_racks r USING (rack_id) WHERE r.is_quarantine LIMIT 1');
        [$status, $json] = $this->stocking('st-3', ['apartment_code' => $code]);
        $this->assertSame([422, 'QUARANTINE_BOX', 'FAILED'], [$status, $json['error_code'], $this->scalar("SELECT sync_status FROM crab_sync_logs WHERE client_reference_id = 'st-3'")]);
    }

    public function testWrongBatchFailed(): void
    {
        $other           = (int) $this->scalar("SELECT batch_header_id FROM crab_batch_headers_all WHERE document_status = 'DRAFT'");
        [$status, $json] = $this->stocking('st-4', ['apartment_code' => $this->box(false), 'batch_header_id' => $other]);
        $this->assertSame([422, 'NOT_IN_BATCH'], [$status, $json['error_code']]);
    }

    public function testWeightOutOfRange(): void
    {
        foreach ([0, 5000, 'abc'] as $i => $w) {
            [$status, $json] = $this->stocking("st-w{$i}", ['apartment_code' => $this->box(false), 'initial_weight_g' => $w]);
            $this->assertSame([422, 'VALIDATION'], [$status, $json['error_code']], (string) $w);
        }
    }

    public function testOtherSiteCannotStock(): void
    {
        $site = ['company_id' => DevSeeder::COMPANY, 'site_id' => 'TAMBAK2'];
        $this->db->table('hr_organization_units')->insert($site + ['site_name' => 'Tambak Dua']);
        $this->db->table('fnd_user')->insert(['user_id' => 'WORKER2', 'user_name' => 'Pekerja Dua', 'user_password' => 'x']);
        $this->db->table('fnd_resp_groups')->insert(['user_id' => 'WORKER2', 'responsibility_id' => 'CRAB_WORKER']);
        $this->db->table('fnd_user_org')->insert($site + ['user_id' => 'WORKER2']);
        $code            = $this->box(false);
        [$status, $json] = $this->stocking('st-5', ['apartment_code' => $code], 'WORKER2');
        $this->assertSame([404, 'APARTMENT_NOT_FOUND'], [$status, $json['error_code']]);
        $this->assertSame('EMPTY', $this->scalar('SELECT apartment_status FROM crab_apartments WHERE apartment_code = ?', [$code]));
    }

    public function testWorkerWithoutRight403(): void
    {
        $this->db->table('fnd_resp_role')->where(['responsibility_id' => 'CRAB_WORKER', 'menu_id' => 'm', 'sub_menu_id' => 'tebar'])->update(['flag_insert' => false]);
        [$status, $json] = $this->stocking('st-6', ['apartment_code' => $this->box(false)]);
        $this->assertSame([403, 'FORBIDDEN'], [$status, $json['error_code']]);
    }

    public function testWebManualEntryStillWorks(): void
    {
        $code = $this->box(false);
        (new App\Services\Crab\FieldEntryService(['user_id' => 'HENDRA', 'company_id' => DevSeeder::COMPANY, 'site_id' => DevSeeder::SITE], $this->db))->stock($code, 150.0, 4000.0, date('Y-m-d'));
        $this->assertSame(['4000.00', null], array_values($this->db->query('SELECT s.seed_unit_cost, s.device_id FROM crab_stockings s JOIN crab_apartments a USING (apartment_id) WHERE a.apartment_code = ? ORDER BY s.stocking_id DESC LIMIT 1', [$code])->getRowArray()));
    }
}
