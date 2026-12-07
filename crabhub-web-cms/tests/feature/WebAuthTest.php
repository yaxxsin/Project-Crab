<?php

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Security\Exceptions\SecurityException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Login web owner/manager, filter auth, dan kontrak JSON stub.
 * Tidak butuh database: CIUnitTestCase memakai mock session (array).
 *
 * @internal
 */
final class WebAuthTest extends CIUnitTestCase
{
    use FeatureTestTrait;

    private const PASSWORD = 'crabhub-demo';
    private const PAGES    = ['beranda', 'budidaya', 'pakan', 'analitik', 'catatan', 'profil'];

    /** Sub-halaman Fase 3: URL => id halaman (data-page). */
    private const SUBPAGES = [
        'budidaya/rak'         => 'rak',
        'pakan/penyesuaian'    => 'penyesuaian',
        'catatan/input-manual' => 'input-manual',
        'profil/peran'         => 'peran',
    ];

    private function owner(): array
    {
        return ['email' => 'hendra@muarasari.id', 'name' => 'Hendra Wijaya', 'initials' => 'HW', 'role' => 'owner', 'roleLabel' => 'Owner'];
    }

    /** Matikan filter csrf global (config Filters dibagikan lewat Factories). */
    private function withoutCsrf(): void
    {
        $filters                    = config('Filters');
        $filters->globals['before'] = array_values(array_diff($filters->globals['before'], ['csrf']));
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

        $result = $this->post('/login', ['email' => 'hendra@muarasari.id', 'password' => self::PASSWORD]);

        $result->assertRedirectTo('/beranda');
        $this->assertSame('owner', session('user')['role'] ?? null);
    }

    public function testWorkerLoginRejected(): void
    {
        $this->withoutCsrf();

        $result = $this->post('/login', ['email' => 'rudi@muarasari.id', 'password' => self::PASSWORD]);

        $this->assertTrue($result->isRedirect());
        $result->assertSessionHas('error', 'Akun pekerja lapangan masuk lewat aplikasi mobile.');
        $this->assertNull(session('user'));
    }

    public function testWrongPasswordRejected(): void
    {
        $this->withoutCsrf();

        $result = $this->post('/login', ['email' => 'hendra@muarasari.id', 'password' => 'salah']);

        $this->assertTrue($result->isRedirect());
        $result->assertSessionHas('error', 'Email atau kata sandi salah.');
        $this->assertNull(session('user'));
    }

    public function testStubLoginOnlyOnDevAndTest(): void
    {
        $this->assertTrue(\App\Controllers\Auth::stubLoginAllowed('development'));
        $this->assertTrue(\App\Controllers\Auth::stubLoginAllowed('testing'));
        $this->assertFalse(\App\Controllers\Auth::stubLoginAllowed('production'));
    }

    public function testLoginWithoutCsrfTokenIsRejected(): void
    {
        $this->expectException(SecurityException::class);

        $this->post('/login', ['email' => 'hendra@muarasari.id', 'password' => self::PASSWORD]);
    }

    public static function ajaxProvider(): iterable
    {
        yield 'beranda' => ['beranda', ['batches', 'apartments', 'alerts', 'tasksToday', 'feedStock']];
        yield 'budidaya' => ['budidaya', ['batches', 'apartments']];
        yield 'pakan' => ['pakan', ['batches', 'feedStock']];
        yield 'analitik' => ['analitik', ['batches', 'apartments', 'costs']];
        yield 'catatan' => ['catatan', ['batches', 'conflicts', 'photos', 'activity']];
        yield 'profil' => ['profil', ['farm', 'workers', 'apartments']];
        yield 'shell' => ['shell', ['batches', 'alerts', 'pendingReviews']];
        yield 'apartments' => ['apartments', ['apartments']];
        yield 'rak' => ['rak', ['batches', 'apartments', 'workers', 'racks']];
        yield 'penyesuaian' => ['penyesuaian', ['batches', 'feedStock', 'stockAdjustments']];
        yield 'input-manual' => ['input-manual', ['batches', 'apartments', 'manualEntries']];
        yield 'peran' => ['peran', ['workers', 'responsibilities', 'menus']];
    }

    /**
     * @dataProvider ajaxProvider
     */
    #[PHPUnit\Framework\Attributes\DataProvider('ajaxProvider')]
    public function testAjaxReturnsPageKeys(string $slug, array $keys): void
    {
        $result = $this->withSession(['user' => $this->owner()])->get('/crab/ajax/' . $slug);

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
            $result = $this->withSession(['user' => $this->owner()])->get('/' . $slug);

            $result->assertOK();
            $this->assertStringContainsString('<main id="view" tabindex="-1" data-page="' . $slug . '"', $result->getBody());
        }
    }

    private function manager(): array
    {
        return ['email' => 'nadia@muarasari.id', 'name' => 'Nadia Rahman', 'initials' => 'NR', 'role' => 'manager', 'roleLabel' => 'Manajer'];
    }

    /** PRD §3: manajer = owner tanpa Analitik keuangan & Kelola akun; ditolak di halaman dan endpoint data. */
    public function testManagerIsDeniedAnalyticsAndAccountManagement(): void
    {
        foreach (['/analitik', '/profil/peran'] as $uri) {
            $result = $this->withSession(['user' => $this->manager()])->get($uri);
            $result->assertStatus(403);
            $result->assertSee('Akses ditolak');
        }
        foreach (['/crab/ajax/analitik', '/crab/ajax/peran'] as $uri) {
            $result = $this->withSession(['user' => $this->manager()])->get($uri);
            $result->assertStatus(403);
            $this->assertSame(['message'], array_keys(json_decode($result->getJSON(), true)), 'tidak ada data yang bocor');
        }
    }

    public function testManagerNavigationHidesDeniedMenus(): void
    {
        $body = $this->withSession(['user' => $this->manager()])->get('/profil')->getBody();

        $this->assertStringNotContainsString('data-page="analitik"', $body);
        $this->assertStringNotContainsString('profil/peran', $body, 'tab Peran & akses tersembunyi');
        $this->assertStringNotContainsString('class="tabs subnav"', $body, 'baris tab hilang bila tinggal satu');
        $this->assertStringContainsString('"profil.pengaturan":"RIED"', $body);
        $this->assertStringNotContainsString('"profil.akun"', $body);
    }

    public function testManagerCanOpenOperationalPages(): void
    {
        foreach (['/beranda', '/budidaya', '/budidaya/rak', '/pakan/penyesuaian', '/catatan/input-manual', '/profil', '/crab/ajax/rak', '/crab/ajax/shell'] as $uri) {
            $this->withSession(['user' => $this->manager()])->get($uri)->assertOK();
        }
    }

    public function testOwnerSeesAllMenus(): void
    {
        $body = $this->withSession(['user' => $this->owner()])->get('/beranda')->getBody();

        $this->assertStringContainsString('data-page="analitik"', $body);
        $this->withSession(['user' => $this->owner()])->get('/profil/peran')->assertOK();
    }

    public function testSubpagesRenderWithParentMenuActive(): void
    {
        foreach (self::SUBPAGES as $uri => $id) {
            $parent = explode('/', $uri)[0];
            $result = $this->withSession(['user' => $this->owner()])->get('/' . $uri);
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
            $this->get('/tidak-ada')->assertStatus(404);
        } catch (PageNotFoundException) {
            $this->addToAssertionCount(1); // tergantung versi, 404 bisa dilempar sebagai exception
        }
    }
}
