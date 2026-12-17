<?php

use App\Database\Seeds\DevSeeder;
use App\Libraries\MenuAccess;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Tests\Support\ApiTestTrait;

/**
 * Fase 14: karantina (F-21), bobot sampel, mortalitas, panen draft (F-22, F-25), rujukan antar entri offline, batch ditutup.
 *
 * @internal
 */
final class CycleEntriesTest extends CIUnitTestCase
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

    /** Box batch berjalan: produksi/karantina, kosong/terisi. */
    private function box(bool $filled, bool $quarantine = false, int $skip = 0): string
    {
        return $this->scalar(
            "SELECT a.apartment_code FROM crab_apartments a JOIN crab_racks r USING (rack_id)
             JOIN crab_batch_apartments ba USING (apartment_id) JOIN crab_batch_headers_all b USING (batch_header_id)
             WHERE b.document_status = 'ACTIVE' AND r.is_quarantine = ? AND a.enabled_flag
               AND " . ($filled ? '' : 'NOT ') . "EXISTS (SELECT 1 FROM crab_cycles c WHERE c.apartment_id = a.apartment_id AND c.cycle_status IN ('GROWING', 'READY_HARVEST'))
             ORDER BY a.apartment_code LIMIT 1 OFFSET ?",
            [$quarantine, $skip],
        );
    }

    private static function item(string $ref, string $endpoint, array $payload, ?string $at = null): array
    {
        return ['client_reference_id' => $ref, 'endpoint' => '/api/mobile/crab/' . $endpoint, 'schema_version' => 1, 'captured_at' => $at ?? date('Y-m-d H:i:s'), 'payload' => $payload];
    }

    private function sync(array $items, string $user = 'RUDI'): array
    {
        [, $json] = $this->api('post', 'offline-sync', ['transactions' => $items], $user);

        return array_column($json['data']['results'], null, 'client_reference_id');
    }

    private function one(string $endpoint, string $ref, array $payload, string $user = 'RUDI', ?string $at = null): array
    {
        return $this->api('post', $endpoint, ['client_reference_id' => $ref, 'schema_version' => 1, 'captured_at' => $at ?? date('Y-m-d H:i:s'), 'payload' => $payload], $user);
    }

    public function testWeightByCycleClientRefInSameBatch(): void
    {
        $r = $this->sync([
            self::item('w-1', 'weight-sample', ['cycle_client_ref' => 's-1', 'weight_g' => 150]),
            self::item('s-1', 'stocking', ['apartment_code' => $this->box(false), 'initial_weight_g' => 120], date('Y-m-d H:i:s', strtotime('-1 minute'))),
        ]);
        $this->assertSame(['POSTED', 'POSTED'], [$r['s-1']['sync_status'], $r['w-1']['sync_status']]);
        $this->assertSame('s-1', $this->scalar("SELECT cycle_client_ref FROM crab_weight_samples WHERE client_reference_id = 'w-1'"));
    }

    public function testWeightRefMissingRetryLater(): void
    {
        $r = $this->sync([self::item('w-2', 'weight-sample', ['cycle_client_ref' => 'belum-ada', 'weight_g' => 150])]);
        $this->assertSame('RETRY_LATER', $r['w-2']['sync_status']);
    }

    public function testSecondWeightSameDayFailed(): void
    {
        $code = $this->box(true);
        $this->assertSame(200, $this->one('weight-sample', 'w-3', ['apartment_code' => $code, 'weight_g' => 200])[0]);
        [$status, $json] = $this->one('weight-sample', 'w-4', ['apartment_code' => $code, 'weight_g' => 201]);
        $this->assertSame([409, 'WEIGHT_EXISTS', 'FAILED'], [$status, $json['error_code'], $json['data']['sync_status']]);
    }

    public function testChildOfConflictRetriesThenFailsAfterReject(): void
    {
        $r = $this->sync([
            self::item('s-c', 'stocking', ['apartment_code' => $this->box(true), 'initial_weight_g' => 120]),
            self::item('w-c', 'weight-sample', ['cycle_client_ref' => 's-c', 'weight_g' => 150]),
        ]);
        $this->assertSame(['CONFLICT', 'RETRY_LATER'], [$r['s-c']['sync_status'], $r['w-c']['sync_status']]);
        $this->db->query("UPDATE crab_sync_logs SET resolution = 'REJECTED', resolved_by = 'HENDRA', resolved_at = CURRENT_TIMESTAMP WHERE client_reference_id = 's-c'");
        $r = $this->sync([self::item('w-c', 'weight-sample', ['cycle_client_ref' => 's-c', 'weight_g' => 150])]);
        $this->assertSame(['FAILED', 'PARENT_REJECTED'], [$r['w-c']['sync_status'], $r['w-c']['error_code']]);
    }

    public function testTransferToQuarantine(): void
    {
        $from = $this->box(true);
        $to   = $this->box(false, true);
        [$status, $json] = $this->one('transfer', 'tr-1', ['apartment_code' => $from, 'to_apartment_code' => $to, 'reason' => 'Capit lemas']);
        $this->assertSame([200, 'POSTED'], [$status, $json['data']['sync_status']]);
        $this->assertSame(['EMPTY', 'QUARANTINE'], [
            $this->scalar('SELECT apartment_status FROM crab_apartments WHERE apartment_code = ?', [$from]),
            $this->scalar('SELECT apartment_status FROM crab_apartments WHERE apartment_code = ?', [$to]),
        ]);
        $this->assertSame($to, $this->scalar("SELECT a.apartment_code FROM crab_cycles c JOIN crab_apartments a USING (apartment_id) JOIN crab_apartment_transfers t USING (cycle_id) WHERE t.client_reference_id = 'tr-1'"));
    }

    public function testTransferRules(): void
    {
        [$status, $json] = $this->one('transfer', 'tr-2', ['apartment_code' => $this->box(true), 'to_apartment_code' => $this->box(false)]);
        $this->assertSame([422, 'QUARANTINE_ONLY'], [$status, $json['error_code']]);
        [$status, $json] = $this->one('transfer', 'tr-3', ['apartment_code' => $this->box(true), 'to_apartment_code' => $this->box(true, false, 1)]);
        $this->assertSame([422, 'QUARANTINE_ONLY'], [$status, $json['error_code']]);
        $q = $this->box(false, true);
        $this->one('transfer', 'tr-4', ['apartment_code' => $this->box(true), 'to_apartment_code' => $q]);
        [$status, $json] = $this->one('transfer', 'tr-5', ['apartment_code' => $this->box(true), 'to_apartment_code' => $q]);
        $this->assertSame([409, 'APARTMENT_OCCUPIED', 'CONFLICT'], [$status, $json['error_code'], $json['data']['sync_status']]);
    }

    public function testMortalityEmptiesBox(): void
    {
        $code            = $this->box(true);
        [$status, $json] = $this->one('mortality', 'm-1', ['apartment_code' => $code, 'cause' => 'Penyakit', 'disposal_method' => 'Dikubur']);
        $this->assertSame([200, 'POSTED'], [$status, $json['data']['sync_status']]);
        $this->assertSame('EMPTY', $this->scalar('SELECT apartment_status FROM crab_apartments WHERE apartment_code = ?', [$code]));
        $this->assertSame(['DEAD', 'Dikubur'], array_values($this->db->query("SELECT c.cycle_status, m.disposal_method FROM crab_mortalities m JOIN crab_cycles c USING (cycle_id) WHERE m.client_reference_id = 'm-1'")->getRowArray()));
        $this->assertSame(422, $this->one('mortality', 'm-2', ['apartment_code' => $this->box(true)])[0], 'cause wajib');
    }

    public function testHarvestCreatesDraftHeaderAndClosesCycle(): void
    {
        $a = $this->box(true);
        $b = $this->box(true, false, 1);
        $this->one('harvest', 'h-1', ['apartment_code' => $a, 'weight_g' => 420, 'grade_code' => 'FI']);
        [$status, $json] = $this->one('harvest', 'h-2', ['apartment_code' => $b, 'weight_g' => 380, 'grade_code' => 'BS']);
        $this->assertSame([200, 'POSTED'], [$status, $json['data']['sync_status']]);
        $h = $this->db->query("SELECT h.document_status, h.total_qty, h.total_weight_kg, count(l.*) AS n FROM crab_harvest_headers h JOIN crab_harvest_lines l USING (harvest_header_id) WHERE h.harvest_date = CURRENT_DATE GROUP BY h.harvest_header_id")->getResultArray();
        $this->assertSame([['document_status' => 'DRAFT', 'total_qty' => '2', 'total_weight_kg' => '0.800', 'n' => '2']], $h);
        $this->assertSame(['HARVESTED', 'EMPTY'], array_values($this->db->query("SELECT c.cycle_status, a.apartment_status FROM crab_harvest_lines l JOIN crab_cycles c USING (cycle_id) JOIN crab_apartments a ON a.apartment_id = l.apartment_id WHERE l.client_reference_id = 'h-1'")->getRowArray()));
        $this->assertSame([422, 'VALIDATION'], [$this->one('harvest', 'h-3', ['apartment_code' => $this->box(true), 'weight_g' => 400, 'grade_code' => 'XX'])[0], 'VALIDATION']);
    }

    public function testHarvestTwiceSameBoxFailed(): void
    {
        $a = $this->box(true);
        $this->one('harvest', 'h-4', ['apartment_code' => $a, 'weight_g' => 420, 'grade_code' => 'FI']);
        [$status, $json] = $this->one('harvest', 'h-5', ['apartment_code' => $a, 'weight_g' => 420, 'grade_code' => 'FI']);
        $this->assertSame([409, 'APARTMENT_EMPTY', 'FAILED'], [$status, $json['error_code'], $json['data']['sync_status']]);
    }

    public function testClosedBatchLateVsConflictVsFailed(): void
    {
        $code = $this->box(true);
        $q    = $this->box(false, true);
        $this->db->query("UPDATE crab_batch_headers_all SET document_status = 'CLOSED', close_date = CURRENT_DATE WHERE document_status = 'ACTIVE'");
        $this->assertSame(200, $this->one('weight-sample', 'cl-1', ['apartment_code' => $code, 'weight_g' => 210])[0]);
        $this->assertSame('LATE', $this->scalar("SELECT sync_flag FROM crab_weight_samples WHERE client_reference_id = 'cl-1'"));
        [$status, $json] = $this->one('transfer', 'cl-2', ['apartment_code' => $code, 'to_apartment_code' => $q]);
        $this->assertSame([409, 'BATCH_CLOSED', 'CONFLICT'], [$status, $json['error_code'], $json['data']['sync_status']]);
        $this->db->query("UPDATE crab_batch_headers_all SET close_date = CURRENT_DATE - 1 WHERE document_status = 'CLOSED' AND close_date = CURRENT_DATE");
        [$status, $json] = $this->one('mortality', 'cl-3', ['apartment_code' => $code, 'cause' => 'Penyakit']);
        $this->assertSame([422, 'BATCH_CLOSED', 'FAILED'], [$status, $json['error_code'], $json['data']['sync_status']]);
    }

    public function testOtherSiteRejected(): void
    {
        $site = ['company_id' => DevSeeder::COMPANY, 'site_id' => 'TAMBAK2'];
        $this->db->table('hr_organization_units')->insert($site + ['site_name' => 'Tambak Dua']);
        $this->db->table('fnd_user')->insert(['user_id' => 'WORKER2', 'user_name' => 'Pekerja Dua', 'user_password' => 'x']);
        $this->db->table('fnd_resp_groups')->insert(['user_id' => 'WORKER2', 'responsibility_id' => 'CRAB_WORKER']);
        $this->db->table('fnd_user_org')->insert($site + ['user_id' => 'WORKER2']);
        $code = $this->box(true);
        foreach ([
            ['weight-sample', ['apartment_code' => $code, 'weight_g' => 150]],
            ['mortality', ['apartment_code' => $code, 'cause' => 'Penyakit']],
            ['harvest', ['apartment_code' => $code, 'weight_g' => 400, 'grade_code' => 'FI']],
            ['transfer', ['apartment_code' => $code, 'to_apartment_code' => $this->box(false, true)]],
        ] as $i => [$ep, $payload]) {
            $this->assertSame(404, $this->one($ep, "o-{$i}", $payload, 'WORKER2')[0], $ep);
        }
        $this->assertSame('GROWING', $this->scalar("SELECT c.cycle_status FROM crab_cycles c JOIN crab_apartments a USING (apartment_id) WHERE a.apartment_code = ? AND c.cycle_status IN ('GROWING','READY_HARVEST')", [$code]));
    }
}
