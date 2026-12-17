<?php

use App\Database\Seeds\DevSeeder;
use App\Libraries\MenuAccess;
use App\Services\UserAuth;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Security\Exceptions\SecurityException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Login web dari fnd_user, filter auth & hak menu dari fnd_resp_role, dan kontrak JSON halaman.
 * DB crab_erp_test berisi DevSeeder; tiap tes di dalam transaksi yang di-rollback.
 *
 * @internal
 */
final class WebAuthTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $refresh     = true;
    protected $migrateOnce = true;
    protected $seedOnce    = true;
    protected $namespace   = null;
    protected $seed        = DevSeeder::class;

    private const PAGES = ['beranda', 'budidaya', 'pakan', 'analitik', 'catatan', 'profil'];

    /** Sub-halaman Fase 3: URL => id halaman (data-page). */
    private const SUBPAGES = [
        'budidaya/rak'         => 'rak',
        'pakan/penyesuaian'    => 'penyesuaian',
        'catatan/input-manual' => 'input-manual',
        'profil/peran'         => 'peran',
    ];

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
        $this->db->resetTransStatus(); // transStrict: kegagalan yang disengaja jangan membatalkan transaksi tes berikutnya
        parent::tearDown();
    }

    /** Sesi berisi user_id saja: WebAuthFilter mengisi sisanya dari DB. */
    private function as(string $userId): static
    {
        return $this->withSession(['user' => ['user_id' => $userId]]);
    }

    /** Matikan filter csrf global (config Filters dibagikan lewat Factories). */
    private function withoutCsrf(): void
    {
        $filters = config('Filters');
        unset($filters->globals['before']['csrf']); // csrf terdaftar dengan pengecualian api/mobile/crab/*
    }

    private function login(string $email, string $password = DevSeeder::PASSWORD)
    {
        return $this->post('/login', ['email' => $email, 'password' => $password]);
    }

    public function testPageWithoutSessionRedirectsToLogin(): void
    {
        $this->get('/beranda')->assertRedirectTo('/login');
    }

    public function testAjaxWithoutSessionRedirectsToLogin(): void
    {
        $result = $this->get('/crab/ajax/beranda');

        $result->assertRedirectTo('/login');
        $this->assertStringNotContainsString('batches', (string) $result->getBody());
    }

    public function testLoginPageOk(): void
    {
        $this->get('/login')->assertOK();
    }

    public function testOwnerLoginSucceeds(): void
    {
        $this->withoutCsrf();

        $this->login('Hendra@MuaraSari.id ')->assertRedirectTo('/beranda');

        $user = session('user');
        $this->assertSame(['HENDRA', 'owner', 'Owner', 'HW', 'PT104', 'MUARASARI', 'Muara Sari', 0.1], [$user['user_id'], $user['role'], $user['roleLabel'], $user['initials'], $user['company_id'], $user['site_id'], $user['farm'], $user['quarantineRatio']]);
        $this->assertNotNull($this->db->table('fnd_user')->where('user_id', 'HENDRA')->get()->getRow()->last_login_at);
    }

    public function testWorkerLoginRejected(): void
    {
        $this->withoutCsrf();

        $result = $this->login('rudi@muarasari.id');

        $this->assertTrue($result->isRedirect());
        $result->assertSessionHas('error', 'Akun pekerja lapangan masuk lewat aplikasi mobile.');
        $this->assertNull(session('user'));
        // Sandi pekerja ini benar: sesi (ci_sessions) hanya boleh membawa email kembali ke form, bukan sandinya.
        $result->assertSessionHas('email', 'rudi@muarasari.id');
        $this->assertStringNotContainsString(DevSeeder::PASSWORD, serialize($_SESSION));
    }

    public function testWrongPasswordAndUnknownEmailGetSameMessage(): void
    {
        $this->withoutCsrf();

        foreach (['hendra@muarasari.id', 'tidak-ada@muarasari.id'] as $email) {
            $result = $this->login($email, 'salah-sandi');
            $result->assertSessionHas('error', 'Email atau kata sandi salah.');
            $this->assertNull(session('user'));
            $this->assertStringNotContainsString('salah-sandi', serialize($_SESSION));
        }
        $this->assertSame('1', (string) $this->db->table('fnd_user')->where('user_id', 'HENDRA')->get()->getRow()->failed_login_count);
    }

    public function testAccountLocksAfterTenFailures(): void
    {
        $this->withoutCsrf();

        for ($i = 0; $i < UserAuth::MAX_FAILED; $i++) {
            $this->login('nadia@muarasari.id', 'salah-sandi');
        }
        $result = $this->login('nadia@muarasari.id');

        $result->assertSessionHas('error', 'Terlalu banyak percobaan gagal. Coba lagi dalam 15 menit.');
        $this->assertNull(session('user'));
        $this->assertNotNull($this->db->table('fnd_user')->where('user_id', 'NADIA')->get()->getRow()->locked_until);

        // Setelah masa kunci lewat, sandi benar diterima lagi.
        $this->db->query("UPDATE fnd_user SET locked_until = CURRENT_TIMESTAMP - interval '1 minute' WHERE user_id = 'NADIA'");
        $this->login('nadia@muarasari.id')->assertRedirectTo('/beranda');
    }

    public function testDisabledAccountCannotLogin(): void
    {
        $this->withoutCsrf();
        $this->db->table('fnd_user')->where('user_id', 'NADIA')->update(['enabled_flag' => false]);

        $this->login('nadia@muarasari.id')->assertSessionHas('error', 'Akun ini sudah dinonaktifkan. Hubungi owner tambak.');
        $this->assertNull(session('user'));
    }

    public function testAccountWithoutFarmCannotLogin(): void
    {
        $this->withoutCsrf();
        $this->db->table('fnd_user_org')->where('user_id', 'NADIA')->update(['enabled_flag' => false]);

        $this->login('nadia@muarasari.id')->assertSessionHas('error', 'Akun ini belum punya peran atau tambak. Hubungi owner tambak.');
        $this->assertNull(session('user'));
    }

    /** F-10: akun yang dinonaktifkan keluar pada request berikutnya, termasuk endpoint data. */
    public function testDisabledAccountLosesSessionImmediately(): void
    {
        $this->db->table('fnd_user')->where('user_id', 'NADIA')->update(['enabled_flag' => false]);

        $this->as('NADIA')->get('/beranda')->assertRedirectTo('/login');
        $this->as('NADIA')->get('/crab/ajax/beranda')->assertRedirectTo('/login');
    }

    public function testStaleOrWorkerSessionIsRejected(): void
    {
        $this->withSession(['user' => ['role' => 'owner', 'name' => 'Sesi lama']])->get('/beranda')->assertRedirectTo('/login');
        $this->as('RUDI')->get('/beranda')->assertRedirectTo('/login');
        $this->as('TIDAK_ADA')->get('/beranda')->assertRedirectTo('/login');
    }

    public function testRoleChangeAppliesOnNextRequest(): void
    {
        $this->as('NADIA')->get('/analitik')->assertStatus(403);

        $this->db->table('fnd_resp_groups')->where('user_id', 'NADIA')->update(['end_date' => date('Y-m-d')]);
        $this->db->table('fnd_resp_groups')->insert(['user_id' => 'NADIA', 'responsibility_id' => 'CRAB_OWNER']);

        $this->as('NADIA')->get('/analitik')->assertOK();
        $this->assertSame('owner', session('user')['role']);
    }

    public function testLoginWithoutCsrfTokenIsRejected(): void
    {
        $this->expectException(SecurityException::class);

        $this->login('hendra@muarasari.id');
    }

    public static function ajaxProvider(): iterable
    {
        yield 'beranda' => ['beranda', ['batches', 'apartments', 'alerts', 'tasksToday', 'feedStock', 'weightTrend']];
        yield 'budidaya' => ['budidaya', ['batches', 'apartments']];
        yield 'pakan' => ['pakan', ['feedStock', 'purchases']];
        yield 'analitik' => ['analitik', ['batches']];
        yield 'catatan' => ['catatan', ['batches', 'conflicts', 'evidences', 'waterReports', 'harvestDrafts']];
        yield 'profil' => ['profil', ['farm', 'thresholds', 'workers', 'apartments']];
        yield 'shell' => ['shell', ['batches', 'alerts', 'pendingReviews']];
        yield 'apartments' => ['apartments', ['apartments']];
        yield 'rak' => ['rak', ['batches', 'apartments', 'workers', 'racks', 'lastBoxNo']];
        yield 'penyesuaian' => ['penyesuaian', ['feedStock', 'stockAdjustments']];
        yield 'input-manual' => ['input-manual', ['batches', 'apartments', 'manualEntries', 'thresholds']];
        yield 'peran' => ['peran', ['workers', 'responsibilities', 'menus', 'racks']];
    }

    /**
     * @dataProvider ajaxProvider
     */
    #[PHPUnit\Framework\Attributes\DataProvider('ajaxProvider')]
    public function testAjaxReturnsPageKeys(string $slug, array $keys): void
    {
        $result = $this->as('HENDRA')->get('/crab/ajax/' . $slug);

        $result->assertOK();
        $data = json_decode($result->getJSON(), true);
        $this->assertIsArray($data);
        $actual = array_keys($data);
        sort($actual);
        sort($keys);
        $this->assertSame($keys, $actual);
    }

    public function testPagesRenderWithSession(): void
    {
        foreach (self::PAGES as $slug) {
            $result = $this->as('HENDRA')->get('/' . $slug);

            $result->assertOK();
            $this->assertStringContainsString('<main id="view" tabindex="-1" data-page="' . $slug . '"', $result->getBody());
        }
    }

    /** PRD §3: manajer = owner tanpa Analitik keuangan & Kelola akun; ditolak di halaman dan endpoint data. */
    public function testManagerIsDeniedAnalyticsAndAccountManagement(): void
    {
        foreach (['/analitik', '/profil/peran'] as $uri) {
            $result = $this->as('NADIA')->get($uri);
            $result->assertStatus(403);
            $result->assertSee('Akses ditolak');
        }
        foreach (['/crab/ajax/analitik', '/crab/ajax/peran'] as $uri) {
            $result = $this->as('NADIA')->get($uri);
            $result->assertStatus(403);
            $json = json_decode($result->getJSON(), true);
            $this->assertSame(['FORBIDDEN', []], [$json['error_code'], $json['data']], 'tidak ada data yang bocor');
        }
    }

    public function testManagerNavigationHidesDeniedMenus(): void
    {
        $body = $this->as('NADIA')->get('/profil')->getBody();

        $this->assertStringNotContainsString('data-page="analitik"', $body);
        $this->assertStringNotContainsString('profil/peran', $body, 'tab Peran & akses tersembunyi');
        $this->assertStringNotContainsString('class="tabs subnav"', $body, 'baris tab hilang bila tinggal satu');
        $this->assertStringContainsString('"profil.pengaturan":"RIED"', $body);
        $this->assertStringNotContainsString('"profil.akun"', $body);
    }

    public function testManagerCanOpenOperationalPages(): void
    {
        foreach (['/beranda', '/budidaya', '/budidaya/rak', '/pakan/penyesuaian', '/catatan/input-manual', '/profil', '/crab/ajax/rak', '/crab/ajax/shell'] as $uri) {
            $this->as('NADIA')->get($uri)->assertOK();
        }
    }

    public function testOwnerSeesAllMenus(): void
    {
        $body = $this->as('HENDRA')->get('/beranda')->getBody();

        $this->assertStringContainsString('data-page="analitik"', $body);
        $this->as('HENDRA')->get('/profil/peran')->assertOK();
    }

    /** Matriks hak dibaca dari fnd_resp_role: mencabut hak baca menutup halaman & endpoint datanya. */
    public function testRightsComeFromDatabase(): void
    {
        $this->db->table('fnd_resp_role')->where(['responsibility_id' => 'CRAB_MANAGER', 'menu_id' => 'pakan', 'sub_menu_id' => 'stok'])->update(['flag_read' => false]);

        $this->as('NADIA')->get('/pakan')->assertStatus(403);
        $this->as('NADIA')->get('/crab/ajax/pakan')->assertStatus(403);
    }

    public function testSubpagesRenderWithParentMenuActive(): void
    {
        foreach (self::SUBPAGES as $uri => $id) {
            $parent = explode('/', $uri)[0];
            $result = $this->as('HENDRA')->get('/' . $uri);
            $result->assertOK();
            $body = $result->getBody();

            $this->assertStringContainsString('<main id="view" tabindex="-1" data-page="' . $id . '"', $body);
            $this->assertMatchesRegularExpression('#data-page="' . $parent . '"[^>]*aria-current="page"#', $body, 'menu induk aktif');
            $this->assertMatchesRegularExpression('#href="[^"]*/' . preg_quote($uri, '#') . '" aria-current="page"#', $body, 'tab sub-halaman aktif');
        }
    }

    public function testUnknownRouteIs404(): void
    {
        try {
            $this->as('HENDRA')->get('/tidak-ada')->assertStatus(404);
        } catch (PageNotFoundException) {
            $this->addToAssertionCount(1); // tergantung versi, 404 bisa dilempar sebagai exception
        }
    }
}
