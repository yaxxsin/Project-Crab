<?php

use CodeIgniter\Router\RouteCollection;

/**
 * Rute web CrabHub. Satu blok per menu sidebar (folder app/Controllers/<Menu>/), urut seperti sidebar.
 *
 * Pola tiap halaman (lihat App\Controllers\CrabController):
 *   GET <url>                                  halaman
 *   GET crab/ajax/<page>                       data JSON halaman
 *   POST|PATCH|DELETE crab/ajax/<page>/…       aksi tulis
 * Hak dari MenuAccessFilter: GET = Baca, POST = Tambah, PATCH = Ubah, DELETE = Hapus, atas menu halaman <page>.
 *
 * @var RouteCollection $routes
 */

// Healthcheck container (publik)
$routes->get('health', 'Health::index');

// Login
$routes->get('login', 'Login\Auth::login');
$routes->post('login', 'Login\Auth::attempt');
$routes->post('logout', 'Login\Auth::logout');

$routes->group('', ['filter' => ['auth', 'menu']], static function (RouteCollection $routes): void {
    $routes->get('/', static fn () => redirect()->to('/beranda'));

    // Layout: topbar & pencarian box di semua halaman.
    $routes->get('crab/ajax/shell', 'Shell::topbar');
    // Foto bukti (F-20): hanya tambak user; berkas tidak tersaji langsung dari writable/.
    $routes->get('crab/evidence/(:num)/view', 'Catatan\Bukti::view/$1');
    $routes->get('crab/ajax/apartments', 'Shell::search');
    // Isi label QR box (K-11): pindaian di web membuka detail box di Beranda; aplikasi lapangan membaca kodenya dari URL.
    $routes->get('a/(:segment)', static fn (string $code) => redirect()->to('/beranda?apt=' . rawurlencode(strtoupper($code))));

    // Beranda
    $routes->get('beranda', 'Beranda\Beranda::index');
    $routes->get('crab/ajax/beranda', 'Beranda\Beranda::data');

    // Budidaya › Batch & apartemen
    $routes->get('budidaya', 'Budidaya\Batch::index');
    $routes->get('crab/ajax/budidaya', 'Budidaya\Batch::data');
    $routes->post('crab/ajax/budidaya', 'Budidaya\Batch::create');
    $routes->patch('crab/ajax/budidaya/mulai', 'Budidaya\Batch::start');
    $routes->patch('crab/ajax/budidaya/karantina', 'Budidaya\Batch::quarantine');
    $routes->patch('crab/ajax/budidaya/jadwal', 'Budidaya\Batch::schedule');
    // Budidaya › Cetak QR (tab di halaman Budidaya)
    $routes->get('crab/ajax/qr', 'Budidaya\Qr::labels');
    // Budidaya › Rak & box
    $routes->get('budidaya/rak', 'Budidaya\Rak::index');
    $routes->get('crab/ajax/rak', 'Budidaya\Rak::data');
    $routes->post('crab/ajax/rak', 'Budidaya\Rak::create');
    $routes->post('crab/ajax/rak/(:segment)/box', 'Budidaya\Rak::generate/$1');
    $routes->patch('crab/ajax/rak/(:segment)', 'Budidaya\Rak::note/$1');
    $routes->delete('crab/ajax/rak/box/(:segment)', 'Budidaya\Rak::removeBox/$1');
    $routes->delete('crab/ajax/rak/(:segment)', 'Budidaya\Rak::remove/$1');

    // Pakan › Stok & pembelian
    $routes->get('pakan', 'Pakan\Stok::index');
    $routes->get('crab/ajax/pakan', 'Pakan\Stok::data');
    $routes->post('crab/ajax/pakan/jenis', 'Pakan\Stok::addItem');
    $routes->delete('crab/ajax/pakan/jenis/(:num)', 'Pakan\Stok::removeItem/$1');
    $routes->post('crab/ajax/pakan/penerimaan', 'Pakan\Stok::receive');
    // Pakan › Penyesuaian stok
    $routes->get('pakan/penyesuaian', 'Pakan\Penyesuaian::index');
    $routes->get('crab/ajax/penyesuaian', 'Pakan\Penyesuaian::data');
    $routes->post('crab/ajax/penyesuaian', 'Pakan\Penyesuaian::adjust');

    // Analitik
    $routes->get('analitik', 'Analitik\Analitik::index');
    $routes->get('crab/ajax/analitik', 'Analitik\Analitik::data');

    // Catatan › Tinjau & bukti
    $routes->get('catatan', 'Catatan\Tinjau::index');
    $routes->get('crab/ajax/catatan', 'Catatan\Tinjau::data');
    $routes->patch('crab/ajax/catatan/tinjau/(:num)', 'Catatan\Tinjau::resolve/$1');
    $routes->patch('crab/ajax/catatan/laporan-air/(:num)', 'Catatan\Tinjau::waterReport/$1');
    $routes->patch('crab/ajax/catatan/panen/(:num)', 'Catatan\Tinjau::harvest/$1');
    // Catatan › Input manual
    $routes->get('catatan/input-manual', 'Catatan\InputManual::index');
    $routes->get('crab/ajax/input-manual', 'Catatan\InputManual::data');
    $routes->post('crab/ajax/input-manual/(tebar|bobot|air|mortalitas)', 'Catatan\InputManual::create/$1');

    // Profil › Tambak & pekerja
    $routes->get('profil', 'Profil\Tambak::index');
    $routes->get('crab/ajax/profil', 'Profil\Tambak::data');
    $routes->patch('crab/ajax/profil', 'Profil\Tambak::update');
    $routes->patch('crab/ajax/profil/ambang', 'Profil\Tambak::thresholds');
    // Profil › Peran & akses
    $routes->get('profil/peran', 'Profil\Peran::index');
    $routes->get('crab/ajax/peran', 'Profil\Peran::data');
    $routes->post('crab/ajax/peran/akun', 'Profil\Peran::addAccount');
    $routes->patch('crab/ajax/peran/akun/(:segment)', 'Profil\Peran::updateAccount/$1');
    $routes->patch('crab/ajax/peran/pekerja/(:segment)', 'Profil\Peran::updateWorker/$1');
});

// API aplikasi lapangan (LLD §5.2). Tanpa sesi & CSRF web; token perangkat lewat filter 'api' (ApiAuthFilter).
$routes->group('api/mobile/crab', ['namespace' => 'App\Controllers\Api'], static function (RouteCollection $routes): void {
    $routes->post('login', 'CrabAuth::login', ['filter' => 'api:public']);
    $routes->match(['get', 'post'], 'app-version/check', 'CrabAuth::appVersion', ['filter' => 'api:noversion']);

    $routes->group('', ['filter' => 'api'], static function (RouteCollection $routes): void {
        $routes->post('logout', 'CrabAuth::logout');
        $routes->get('legal-context', 'CrabMobile::legalContext');
        $routes->post('device', 'CrabMobile::device');
        $routes->get('bootstrap', 'CrabMobile::bootstrap');
        $routes->get('changes', 'CrabMobile::changes');
        $routes->get('apartment/(:segment)', 'CrabMobile::apartment/$1');
        $routes->post('offline-sync', 'CrabSync::batch');
        $routes->get('tasks', 'CrabMobile::tasks');
        $routes->get('history', 'CrabMobile::history');
        $routes->post('evidence/upload', 'CrabEvidence::upload');
        $routes->post('(evidence/meta)', 'CrabMobile::transaction/$1');
        $routes->post('(stocking|transfer|weight-sample|mortality|harvest|stock-transfer|feeding|water-log|water-report|task-line|task-complete)', 'CrabMobile::transaction/$1');
    });
});
