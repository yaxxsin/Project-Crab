<?php

use App\Database\Seeds\DevSeeder;
use App\Libraries\MenuAccess;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Tests\Support\ApiTestTrait;

/**
 * Fase 19: riwayat entri HP (F-17): status per entri milik user ini.
 *
 * @internal
 */
final class HistoryTest extends CIUnitTestCase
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

    private function log(string $ref, string $user, string $status = 'POSTED', ?string $resolution = null): void
    {
        $this->db->table('crab_sync_logs')->insert(['company_id' => DevSeeder::COMPANY, 'site_id' => DevSeeder::SITE, 'client_reference_id' => $ref,
            'user_id' => $user, 'endpoint' => '/api/mobile/crab/weight-sample', 'schema_version' => 1, 'payload' => '{}', 'captured_at' => date('Y-m-d H:i:s'),
            'sync_status' => $status, 'error_code' => $status === 'CONFLICT' ? 'APARTMENT_OCCUPIED' : null, 'resolution' => $resolution]);
    }

    public function testHistoryOnlyOwnEntries(): void
    {
        $this->log('h-r1', 'RUDI');
        $this->log('h-r2', 'RUDI');
        $this->log('h-s1', 'SITI');
        [$status, $json] = $this->api('get', 'history');
        $this->assertSame(200, $status);
        $this->assertSame(['h-r2', 'h-r1'], array_column($json['data']['entries'], 'client_reference_id'), 'terbaru dulu, hanya milik RUDI');
        $this->assertSame('weight_sample', $json['data']['entries'][0]['kind']);
    }

    public function testHistoryPaginationCap(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->log("h-p{$i}", 'RUDI');
        }
        $this->assertSame(200, $this->api('get', 'history?per_page=500')[1]['data']['per_page']);
        $page2 = $this->api('get', 'history?per_page=2&page=2')[1]['data'];
        $this->assertSame(['h-p0'], array_column($page2['entries'], 'client_reference_id'));
        $this->assertSame(50, $this->api('get', 'history?per_page=abc')[1]['data']['per_page']);
    }

    public function testHistoryShowsConflictAndResolution(): void
    {
        $this->log('h-c1', 'RUDI', 'CONFLICT', 'REJECTED');
        $e = $this->api('get', 'history')[1]['data']['entries'][0];
        $this->assertSame(['CONFLICT', 'APARTMENT_OCCUPIED', 'REJECTED'], [$e['sync_status'], $e['error_code'], $e['resolution']]);
    }
}
