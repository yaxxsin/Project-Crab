<?php

use App\Database\Seeds\DevSeeder;
use App\Libraries\MenuAccess;
use App\Services\Crab\AccountService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Tests\Support\ApiTestTrait;

/**
 * Fase 11: login mobile, token per perangkat (hash), filter API, versi aplikasi, registrasi perangkat, konteks tambak.
 *
 * @internal
 */
final class AuthTest extends CIUnitTestCase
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

    private function bearer(string $token): array
    {
        return ['Authorization' => 'Bearer ' . $token];
    }

    public function testLoginReturnsTokenStoredAsHash(): void
    {
        [$status, $json] = $this->api('post', 'login', ['email' => 'rudi@muarasari.id', 'password' => DevSeeder::PASSWORD, 'device_id' => 'HP-1'], null);
        $this->assertSame(200, $status);
        $token = $json['data']['token'];
        $this->assertSame(64, strlen($token));
        $this->assertSame('worker', $json['data']['user']['role']);
        $this->assertSame(0, (int) $this->scalar('SELECT count(*) FROM fnd_user_tokens WHERE token_hash = ?', [$token]));
        $this->assertSame('HP-1', $this->scalar('SELECT device_id FROM fnd_user_tokens WHERE token_hash = ?', [hash('sha256', $token)]));
        $this->assertSame(200, $this->api('get', 'legal-context', [], null, $this->bearer($token))[0]);
    }

    public function testWrongPasswordGeneric(): void
    {
        [$status, $json] = $this->api('post', 'login', ['email' => 'rudi@muarasari.id', 'password' => 'salah-sandi-x', 'device_id' => 'HP-1'], null);
        $this->assertSame([401, 'INVALID_CREDENTIALS'], [$status, $json['error_code']]);
        $this->assertSame(0, (int) $this->scalar('SELECT count(*) FROM fnd_user_tokens'));
    }

    public function testNoTokenIs401(): void
    {
        [$status, $json] = $this->api('get', 'legal-context', [], null);
        $this->assertSame([401, 'TOKEN_INVALID'], [$status, $json['error_code']]);
    }

    public function testRevokedTokenIs401(): void
    {
        $token = $this->token();
        $this->db->query('UPDATE fnd_user_tokens SET revoked_at = CURRENT_TIMESTAMP');
        $this->assertSame(401, $this->api('get', 'legal-context', [], null, $this->bearer($token))[0]);
    }

    public function testExpiredTokenIs401(): void
    {
        $token = $this->token();
        $this->db->query("UPDATE fnd_user_tokens SET expires_at = CURRENT_TIMESTAMP - interval '1 minute'");
        $this->assertSame(401, $this->api('get', 'legal-context', [], null, $this->bearer($token))[0]);
    }

    public function testUseExtendsExpiry(): void
    {
        $token = $this->token();
        $this->db->query("UPDATE fnd_user_tokens SET expires_at = CURRENT_TIMESTAMP + interval '1 day'");
        $this->api('get', 'legal-context', [], null, $this->bearer($token));
        $this->assertGreaterThan(29, (float) $this->scalar("SELECT extract(epoch FROM expires_at - CURRENT_TIMESTAMP) / 86400 FROM fnd_user_tokens"));
    }

    public function testDisabledUserTokenRevoked(): void
    {
        $token = $this->token();
        (new AccountService(['user_id' => 'HENDRA', 'company_id' => DevSeeder::COMPANY, 'site_id' => DevSeeder::SITE], $this->db))->setActive('RUDI', false);
        $this->assertNotNull($this->scalar('SELECT revoked_at FROM fnd_user_tokens WHERE user_id = ?', ['RUDI']));
        [$status, $json] = $this->api('get', 'legal-context', [], null, $this->bearer($token));
        $this->assertSame([401, 'TOKEN_INVALID'], [$status, $json['error_code']]);
    }

    public function testOldBuildIs426(): void
    {
        [$status, $json] = $this->api('get', 'legal-context', [], 'RUDI', ['X-App-Build' => '0']);
        $this->assertSame([426, 'APP_UPDATE_REQUIRED'], [$status, $json['error_code']]);
        [$status, $json] = $this->api('post', 'login', ['email' => 'rudi@muarasari.id', 'password' => DevSeeder::PASSWORD, 'device_id' => 'HP-1'], null, ['X-App-Build' => '0']);
        $this->assertSame(426, $status);
        [$status, $json] = $this->api('get', 'app-version/check', [], null, ['X-App-Build' => '0']);
        $this->assertSame([200, true], [$status, $json['data']['update_required']]);
        $this->assertSame(1, (int) $this->scalar('SELECT count(*) FROM fnd_mobile_app_version_check_logs WHERE update_required'));
    }

    public function testLogoutRevokesOnlyThisDevice(): void
    {
        $a = $this->token('RUDI', 'HP-A');
        $b = $this->token('RUDI', 'HP-B');
        $this->assertSame(200, $this->api('post', 'logout', [], null, $this->bearer($a))[0]);
        $this->assertSame(401, $this->api('get', 'legal-context', [], null, $this->bearer($a))[0]);
        $this->assertSame(200, $this->api('get', 'legal-context', [], null, $this->bearer($b) + ['X-Device-Id' => 'HP-B'])[0]);
    }

    public function testDeviceUpsert(): void
    {
        $body = ['platform' => 'ANDROID', 'app_version' => '1.0.0', 'build_number' => 1, 'fcm_token' => 'fcm-1'];
        $this->assertSame(200, $this->api('post', 'device', $body)[0]);
        $this->assertSame(200, $this->api('post', 'device', ['fcm_token' => 'fcm-2'] + $body)[0]);
        $this->assertSame(['1', 'fcm-2'], array_values($this->db->query('SELECT count(*) AS n, max(fcm_token) AS t FROM crab_device_registrations')->getRowArray()));
    }

    public function testLegalContextOtherSiteNotLeaked(): void
    {
        $site = ['company_id' => DevSeeder::COMPANY, 'site_id' => 'TAMBAK2'];
        $this->db->table('hr_organization_units')->insert($site + ['site_name' => 'Tambak Dua']);
        $this->db->table('fnd_user')->insert(['user_id' => 'WORKER2', 'user_name' => 'Pekerja Dua', 'user_password' => 'x']);
        $this->db->table('fnd_resp_groups')->insert(['user_id' => 'WORKER2', 'responsibility_id' => 'CRAB_WORKER']);
        $this->db->table('fnd_user_org')->insert($site + ['user_id' => 'WORKER2']);
        [$status, $json] = $this->api('get', 'legal-context', [], 'WORKER2');
        $this->assertSame([200, 'TAMBAK2', 'Tambak Dua'], [$status, $json['data']['site_id'], $json['data']['site_name']]);
    }
}
