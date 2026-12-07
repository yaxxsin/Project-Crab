<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('login', 'Auth::login');
$routes->post('login', 'Auth::attempt');
$routes->post('logout', 'Auth::logout');

$routes->group('', ['filter' => 'auth'], static function (RouteCollection $routes): void {
    $routes->get('/', static fn () => redirect()->to('/beranda'));
    $routes->get('beranda', 'Crab\Dashboard::index');
    $routes->get('budidaya', 'Crab\Batch::index');
    $routes->get('pakan', 'Crab\Stock::index');
    $routes->get('analitik', 'Crab\Analytics::index');
    $routes->get('catatan', 'Crab\SyncReview::index');
    $routes->get('profil', 'Crab\Setting::index');

    $routes->get('crab/ajax/shell', 'Crab\Ajax\Stub::shell');
    $routes->get('crab/ajax/apartments', 'Crab\Ajax\Stub::apartments');
    $routes->get('crab/ajax/(beranda|budidaya|pakan|analitik|catatan|profil)', 'Crab\Ajax\Stub::page/$1');
});
