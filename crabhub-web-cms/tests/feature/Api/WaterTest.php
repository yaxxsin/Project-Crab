<?php

use App\Database\Seeds\DevSeeder;
use App\Libraries\MenuAccess;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Tests\Support\ApiTestTrait;

/**
 * Fase 16: cek air mingguan (F-19), laporan masalah air, notifikasi owner/manager (juga untuk konflik sync).
 *
 * @internal
 */
final class WaterTest extends CIUnitTestCase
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
        // Seeder mungkin sudah mencatat cek air minggu ini; mulai dari minggu bersih.
        $this->db->query("DELETE FROM crab_water_quality_logs WHERE iso_week = to_char(CURRENT_DATE, 'IYYY-\"W\"IW')");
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

    private function send(string $endpoint, string $ref, array $payload, string $user = 'RUDI'): array
    {
        return $this->api('post', $endpoint, ['client_reference_id' => $ref, 'schema_version' => 1, 'captured_at' => date('Y-m-d H:i:s'), 'payload' => $payload], $user);
    }

    private static function water(string $rack = 'A', float $temp = 28): array
    {
        return ['rack_code' => $rack, 'temperature_c' => $temp, 'salinity_ppt' => 20, 'dissolved_oxygen' => 5, 'ph' => 7.8];
    }

    private function notifications(string $type): array
    {
        return array_column($this->db->query('SELECT user_id FROM crab_notifications WHERE notif_type = ? ORDER BY user_id', [$type])->getResultArray(), 'user_id');
    }

    public function testNormalWaterNoNotification(): void
    {
        [$status, $json] = $this->send('water-log', 'wl-1', self::water());
        $this->assertSame([200, 'POSTED'], [$status, $json['data']['sync_status']]);
        $this->assertSame('f', $this->scalar("SELECT is_out_of_range FROM crab_water_quality_logs WHERE client_reference_id = 'wl-1'"));
        $this->assertSame([], $this->notifications('WATER_ALERT'));
    }

    public function testOutOfRangeNotifiesOwnerAndManager(): void
    {
        $this->send('water-log', 'wl-2', self::water('A', 40));
        $this->assertSame('t', $this->scalar("SELECT is_out_of_range FROM crab_water_quality_logs WHERE client_reference_id = 'wl-2'"));
        $this->assertNotNull($this->scalar("SELECT action_advice FROM crab_water_quality_logs WHERE client_reference_id = 'wl-2'"));
        $this->assertSame(['HENDRA', 'NADIA'], $this->notifications('WATER_ALERT'));
        $this->assertSame('PENDING', $this->scalar("SELECT DISTINCT push_status FROM crab_notifications WHERE notif_type = 'WATER_ALERT'"));
    }

    public function testSecondCheckSameWeekFailed(): void
    {
        $this->send('water-log', 'wl-3', self::water());
        [$status, $json] = $this->send('water-log', 'wl-4', self::water(), 'SITI');
        $this->assertSame([409, 'WATER_CHECK_EXISTS', 'FAILED'], [$status, $json['error_code'], $json['data']['sync_status']]);
    }

    public function testPhysicalRangeValidation(): void
    {
        $this->assertSame([422, 'VALIDATION'], [$this->send('water-log', 'wl-5', self::water('A', 46))[0], 'VALIDATION']);
        $bad = self::water();
        $bad['ph'] = 15;
        $this->assertSame(422, $this->send('water-log', 'wl-6', $bad)[0]);
        unset($bad['ph']);
        $bad['dissolved_oxygen'] = 21;
        $this->assertSame(422, $this->send('water-log', 'wl-7', $bad)[0]);
    }

    public function testWaterReportOpen(): void
    {
        [$status, $json] = $this->send('water-report', 'wr-1', ['rack_code' => 'B', 'issue' => 'Air keruh', 'note' => 'Bau']);
        $this->assertSame([200, 'POSTED'], [$status, $json['data']['sync_status']]);
        $this->assertSame('OPEN', $this->scalar("SELECT report_status FROM crab_water_reports WHERE client_reference_id = 'wr-1'"));
        $this->assertSame(['HENDRA', 'NADIA'], $this->notifications('WATER_ALERT'));
        $this->assertSame(422, $this->send('water-report', 'wr-2', ['rack_code' => 'B'])[0], 'issue wajib');
    }

    public function testOtherSiteRack404(): void
    {
        $this->assertSame([404, 'RACK_NOT_FOUND'], [$this->send('water-log', 'wl-8', self::water('ZZ'))[0], 'RACK_NOT_FOUND']);
        $this->assertSame(404, $this->send('water-report', 'wr-3', ['rack_code' => 'ZZ', 'issue' => 'Keruh'])[0]);
    }

    public function testConflictNotifiesOwner(): void
    {
        $code = $this->scalar("SELECT a.apartment_code FROM crab_apartments a JOIN crab_cycles c USING (apartment_id) WHERE c.cycle_status = 'GROWING' LIMIT 1");
        [, $json] = $this->send('stocking', 'cf-1', ['apartment_code' => $code, 'initial_weight_g' => 100]);
        $this->assertSame('CONFLICT', $json['data']['sync_status']);
        $this->assertSame(['HENDRA', 'NADIA'], $this->notifications('SYNC_CONFLICT'));
        $this->assertSame('SYNC_LOG', $this->scalar("SELECT DISTINCT ref_doc_type FROM crab_notifications WHERE notif_type = 'SYNC_CONFLICT'"));
    }
}
