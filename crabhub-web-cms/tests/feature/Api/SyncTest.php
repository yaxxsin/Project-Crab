<?php

use App\Database\Seeds\DevSeeder;
use App\Libraries\MenuAccess;
use App\Services\Crab\Sync\Handlers\Handler;
use App\Services\Crab\Sync\RetryLater;
use App\Services\Crab\Sync\SyncItem;
use App\Services\Crab\Sync\SyncService;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Tests\Support\ApiTestTrait;

/** Handler tiruan: mencatat urutan pemanggilan; payload {fail: 'runtime'|'retry'} memicu galat. */
final class RecordingHandler implements Handler
{
    public const TARGET = 'crab_racks';

    /** @var list<string> */
    public static array $calls = [];

    /** @var array<string, string> client ref => sync_flag yang diterima handler */
    public static array $flags = [];

    public function __construct(array $user, BaseConnection $db)
    {
    }

    public function handle(SyncItem $item): int
    {
        self::$calls[]                 = $item->kind . ':' . $item->clientRef;
        self::$flags[$item->clientRef] = $item->syncFlag;

        return match ($item->payload['fail'] ?? null) {
            'runtime' => throw new RuntimeException('boom'),
            'retry'   => throw new RetryLater('Rujukan belum ada.'),
            default   => 1,
        };
    }
}

/** Handler tiruan untuk balapan: entri yang sama "sudah di-commit" oleh request lain lewat koneksi terpisah. */
final class RacingHandler implements Handler
{
    public const TARGET = 'crab_racks';

    /** @var \PgSql\Connection|null sesi Postgres kedua (request lain) */
    public static $other;

    public static function connect(): void
    {
        $c           = config('Database')->tests;
        self::$other = pg_connect(sprintf("host=%s port=%d dbname=%s user=%s password='%s'", $c['hostname'], $c['port'], $c['database'], $c['username'], addcslashes($c['password'], "'\\")), PGSQL_CONNECT_FORCE_NEW);
    }

    public function __construct(array $user, BaseConnection $db)
    {
    }

    public function handle(SyncItem $item): int
    {
        pg_query_params(self::$other, "INSERT INTO crab_sync_logs (company_id, site_id, client_reference_id, user_id, endpoint, schema_version, payload, captured_at, sync_status, target_table, target_id)
            VALUES ($1, $2, $3, 'RUDI', '/api/mobile/crab/stocking', 1, '{}', $4, 'POSTED', 'crab_racks', 7)", [DevSeeder::COMPANY, DevSeeder::SITE, $item->clientRef, $item->capturedAt]);

        return 7;
    }
}

/** Request lain sudah mencatat hasil ref ini; request ini lalu kena aturan bisnis (mis. FEEDING_DUPLICATE dari baris request lain). */
final class RacingRuleHandler implements Handler
{
    public const TARGET = 'crab_racks';

    public function __construct(array $user, BaseConnection $db)
    {
    }

    public function handle(SyncItem $item): int
    {
        pg_query_params(RacingHandler::$other, "INSERT INTO crab_sync_logs (company_id, site_id, client_reference_id, user_id, endpoint, schema_version, payload, captured_at, sync_status, target_table, target_id)
            VALUES ($1, $2, $3, 'RUDI', '/api/mobile/crab/feeding', 1, '{}', $4, 'POSTED', 'crab_feeding_lines', 9)", [DevSeeder::COMPANY, DevSeeder::SITE, $item->clientRef, $item->capturedAt]);

        throw new \App\Services\Crab\RuleException('FEEDING_DUPLICATE', 'Rak ini sudah diberi pakan hari ini.', 409);
    }
}

/**
 * Fase 13: mesin offline-sync — idempotensi, urutan resmi, RETRY_LATER, galat tak terduga, validasi item, jam perangkat.
 *
 * @internal
 */
final class SyncTest extends CIUnitTestCase
{
    use ApiTestTrait;
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $refresh     = true;
    protected $migrateOnce = true;
    protected $seedOnce    = true;
    protected $namespace   = null;
    protected $seed        = DevSeeder::class;

    private const USER = ['user_id' => 'RUDI', 'role' => 'worker', 'company_id' => DevSeeder::COMPANY, 'site_id' => DevSeeder::SITE, 'device_id' => 'TEST-DEVICE'];

    protected function setUp(): void
    {
        parent::setUp();
        MenuAccess::forget();
        RecordingHandler::$calls = RecordingHandler::$flags = [];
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

    private static function item(string $ref, string $endpoint, array $payload = [], ?string $at = null): array
    {
        return ['client_reference_id' => $ref, 'endpoint' => '/api/mobile/crab/' . $endpoint, 'schema_version' => 1,
            'captured_at' => $at ?? date('Y-m-d H:i:s'), 'payload' => $payload];
    }

    private function fake(string $handler = RecordingHandler::class): SyncService
    {
        $all = array_fill_keys(SyncService::ORDER, $handler);

        return new SyncService(self::USER, $this->db, $all);
    }

    private function statuses(array $out): array
    {
        return array_column($out['results'], 'sync_status', 'client_reference_id');
    }

    public function testResendIsDuplicateWithSameTarget(): void
    {
        $svc   = $this->fake();
        $first = $svc->process([self::item('r1', 'stocking')], null);
        $again = $svc->process([self::item('r1', 'stocking')], null);
        $this->assertSame(['r1' => 'POSTED'], $this->statuses($first));
        $this->assertSame(['r1' => 'DUPLICATE'], $this->statuses($again));
        $this->assertSame(1, $again['results'][0]['target_id']);
        $this->assertSame(['stocking:r1'], RecordingHandler::$calls);
        $this->assertSame(1, (int) $this->db->query("SELECT count(*) AS n FROM crab_sync_logs WHERE client_reference_id = 'r1'")->getRow()->n);
    }

    public function testConcurrentDuplicateViaUniqueViolation(): void
    {
        // Sesi Postgres kedua sungguhan: pg_connect memakai ulang sesi bila string koneksinya sama.
        RacingHandler::connect();

        try {
            $out = $this->fake(RacingHandler::class)->process([self::item('race-1', 'stocking')], null);
            $this->assertSame(['race-1' => 'DUPLICATE'], $this->statuses($out));
            $this->assertSame(7, $out['results'][0]['target_id']);
        } finally {
            pg_query(RacingHandler::$other, "DELETE FROM crab_sync_logs WHERE client_reference_id = 'race-1'");
            pg_close(RacingHandler::$other);
        }
    }

    public function testOrderAppliedRegardlessOfInputOrder(): void
    {
        $at = date('Y-m-d H:i:s', strtotime('-5 minutes'));
        $this->fake()->process([
            self::item('t1', 'task-complete', [], $at),
            self::item('w1', 'weight-sample', [], $at),
            self::item('s2', 'stocking', [], date('Y-m-d H:i:s')),
            self::item('s1', 'stocking', [], $at),
            self::item('e1', 'evidence/meta', [], $at),
        ], null);
        $this->assertSame(['stocking:s1', 'stocking:s2', 'weight_sample:w1', 'evidence_meta:e1', 'task_complete:t1'], RecordingHandler::$calls);
    }

    public function testRetryLaterNotLoggedAndRetried(): void
    {
        $svc = $this->fake();
        $this->assertSame(['x1' => 'RETRY_LATER'], $this->statuses($svc->process([self::item('x1', 'stocking', ['fail' => 'retry'])], null)));
        $this->assertSame(0, (int) $this->db->query("SELECT count(*) AS n FROM crab_sync_logs WHERE client_reference_id = 'x1'")->getRow()->n);
        $this->assertSame(['x1' => 'POSTED'], $this->statuses($svc->process([self::item('x1', 'stocking')], null)));
    }

    public function testUnexpectedErrorStopsAndRetriesRest(): void
    {
        $out = $this->fake()->process([
            self::item('u1', 'stocking'),
            self::item('u2', 'stocking', ['fail' => 'runtime']),
            self::item('u3', 'stocking'),
        ], null);
        $this->assertSame(['u1' => 'POSTED', 'u2' => 'RETRY_LATER', 'u3' => 'RETRY_LATER'], $this->statuses($out));
        $this->assertSame(['stocking:u1', 'stocking:u2'], RecordingHandler::$calls);
        $this->assertSame(['u1'], array_column($this->db->query("SELECT client_reference_id FROM crab_sync_logs WHERE client_reference_id LIKE 'u%'")->getResultArray(), 'client_reference_id'));
    }

    public function testConcurrentDuplicateWhenRuleFiresAfterOtherCommit(): void
    {
        RacingHandler::connect();

        try {
            $out = $this->fake(RacingRuleHandler::class)->process([self::item('race-2', 'feeding'), self::item('race-3', 'stocking')], null);
            $this->assertSame('DUPLICATE', $this->statuses($out)['race-2']);
            $this->assertSame(9, $out['results'][0]['target_id']);
        } finally {
            pg_query(RacingHandler::$other, "DELETE FROM crab_sync_logs WHERE client_reference_id IN ('race-2', 'race-3')");
            pg_close(RacingHandler::$other);
        }
    }

    public function testDataPostgresRejectsFailsInsteadOfBlockingQueue(): void
    {
        $out = $this->fake()->process([
            self::item('nul-1', 'stocking', ['note' => "a\u{0000}b"]),
            self::item('y0-1', 'stocking', [], '0000-01-01 00:00:00'),
            self::item('ok-1', 'stocking'),
        ], null);
        $this->assertSame(['nul-1' => 'FAILED', 'y0-1' => 'FAILED', 'ok-1' => 'POSTED'], $this->statuses($out));
        $this->assertSame(['VALIDATION', 'VALIDATION'], array_slice(array_column($out['results'], 'error_code'), 0, 2));
    }

    public function testFutureOrBadCapturedAtFails(): void
    {
        $out = $this->fake()->process([
            self::item('f1', 'stocking', [], date('Y-m-d H:i:s', strtotime('+11 minutes'))),
            self::item('f2', 'stocking', [], '17-12-2026'),
            ['client_reference_id' => '', 'endpoint' => '/api/mobile/crab/stocking', 'schema_version' => 1, 'captured_at' => date('Y-m-d H:i:s'), 'payload' => []],
            array_replace(self::item('f4', 'stocking'), ['schema_version' => 9]),
        ], null);
        $this->assertSame(['FAILED', 'FAILED', 'FAILED', 'FAILED'], array_column($out['results'], 'sync_status'));
        $this->assertSame(['VALIDATION'], array_values(array_unique(array_column($out['results'], 'error_code'))));
        $this->assertSame([], RecordingHandler::$calls);
    }

    public function testClockSkewMarksLate(): void
    {
        $this->db->table('crab_device_registrations')->insert(['company_id' => DevSeeder::COMPANY, 'site_id' => DevSeeder::SITE, 'device_id' => 'TEST-DEVICE', 'user_id' => 'RUDI']);
        $this->fake()->process([self::item('k1', 'stocking')], date('Y-m-d H:i:s', strtotime('-15 minutes')));
        $this->assertGreaterThanOrEqual(899, (int) $this->db->query("SELECT clock_skew_sec FROM crab_device_registrations WHERE device_id = 'TEST-DEVICE'")->getRow()->clock_skew_sec);
        $this->assertSame('LATE', RecordingHandler::$flags['k1']);
        $this->fake()->process([self::item('k2', 'stocking')], date('Y-m-d H:i:s'));
        $this->assertSame('OK', RecordingHandler::$flags['k2']);
    }

    public function testUnknownEndpointFailed(): void
    {
        $out = $this->fake()->process([self::item('n1', 'teleport')], null);
        $this->assertSame([['n1', 'FAILED', 'UNKNOWN_ENDPOINT']], array_map(static fn ($r) => [$r['client_reference_id'], $r['sync_status'], $r['error_code']], $out['results']));
    }

    public function testOfflineSyncHttpShapeAndLimit(): void
    {
        [$status, $json] = $this->api('post', 'offline-sync', ['device_id' => 'TEST-DEVICE', 'app_build' => 1, 'transactions' => [self::item('h1', 'teleport')]]);
        $this->assertSame([200, 'FAILED'], [$status, $json['data']['results'][0]['sync_status']]);
        $this->assertArrayHasKey('sync_cursor', $json['data']);
        $many = array_map(static fn (int $i): array => self::item("m{$i}", 'teleport'), range(1, 51));
        $this->assertSame([422, 'BATCH_TOO_LARGE'], [$this->api('post', 'offline-sync', ['transactions' => $many])[0], $this->api('post', 'offline-sync', ['transactions' => $many])[1]['error_code']]);
        $this->assertSame(422, $this->api('post', 'offline-sync', ['transactions' => 'x'])[0]);
    }
}
