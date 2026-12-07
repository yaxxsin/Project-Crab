<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('login', 'Auth::login');
$routes->post('login', 'Auth::attempt');
$routes->post('logout', 'Auth::logout');

$routes->group('', ['filter' => ['auth', 'menu']], static function (RouteCollection $routes): void {
    $routes->get('/', static fn () => redirect()->to('/beranda'));
    $routes->get('beranda', 'Crab\Dashboard::index');
    $routes->get('budidaya', 'Crab\Batch::index');
    $routes->get('pakan', 'Crab\Stock::index');
    $routes->get('analitik', 'Crab\Analytics::index');
    $routes->get('catatan', 'Crab\SyncReview::index');
    $routes->get('profil', 'Crab\Setting::index');
    $routes->get('budidaya/rak', 'Crab\Apartment::index');
    $routes->get('pakan/penyesuaian', 'Crab\Stock::adjustment');
    $routes->get('catatan/input-manual', 'Crab\ManualEntry::index');
    $routes->get('profil/peran', 'Setup\Responsibility::index');

    // Isi label QR box (K-11): pindaian di web membuka detail box di Beranda; aplikasi lapangan membaca kodenya dari URL.
    $routes->get('a/(:segment)', static fn (string $code) => redirect()->to('/beranda?apt=' . rawurlencode(strtoupper($code))));
    $routes->get('crab/ajax/shell', 'Crab\Ajax\Page::shell');
    $routes->get('crab/ajax/qr', 'Crab\Ajax\Page::qr');
    $routes->get('crab/ajax/apartments', 'Crab\Ajax\Page::apartments');
    $routes->get('crab/ajax/(beranda|budidaya|pakan|analitik|catatan|profil|rak|penyesuaian|input-manual|peran)', 'Crab\Ajax\Page::show/$1');

    // Aksi tulis (Fase 8). Hak dari metode HTTP di MenuAccessFilter: POST = Tambah, PATCH = Ubah, DELETE = Hapus.
    $routes->post('crab/ajax/input-manual/(tebar|bobot|air|mortalitas)', 'Crab\Ajax\FieldEntry::create/$1');
    $routes->post('crab/ajax/pakan/jenis', 'Crab\Ajax\Feed::addItem');
    $routes->delete('crab/ajax/pakan/jenis/(:num)', 'Crab\Ajax\Feed::removeItem/$1');
    $routes->post('crab/ajax/pakan/penerimaan', 'Crab\Ajax\Feed::receive');
    $routes->post('crab/ajax/penyesuaian', 'Crab\Ajax\Feed::adjust');
    $routes->post('crab/ajax/rak', 'Crab\Ajax\Rack::create');
    $routes->post('crab/ajax/rak/(:segment)/box', 'Crab\Ajax\Rack::generate/$1');
    $routes->patch('crab/ajax/rak/(:segment)', 'Crab\Ajax\Rack::note/$1');
    $routes->delete('crab/ajax/rak/box/(:segment)', 'Crab\Ajax\Rack::removeBox/$1');
    $routes->delete('crab/ajax/rak/(:segment)', 'Crab\Ajax\Rack::remove/$1');
    $routes->post('crab/ajax/budidaya', 'Crab\Ajax\Batch::create');
    $routes->patch('crab/ajax/budidaya/mulai', 'Crab\Ajax\Batch::start');
    $routes->patch('crab/ajax/budidaya/karantina', 'Crab\Ajax\Batch::quarantine');
    $routes->patch('crab/ajax/profil', 'Crab\Ajax\Profile::update');
    $routes->patch('crab/ajax/profil/ambang', 'Crab\Ajax\Profile::thresholds');
    $routes->patch('crab/ajax/peran/pekerja/(:segment)', 'Crab\Ajax\Account::updateWorker/$1');
    $routes->post('crab/ajax/peran/akun', 'Crab\Ajax\Account::addAccount');
    $routes->patch('crab/ajax/peran/akun/(:segment)', 'Crab\Ajax\Account::updateAccount/$1');
});
