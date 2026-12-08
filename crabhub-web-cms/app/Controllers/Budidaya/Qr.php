<?php

namespace App\Controllers\Budidaya;

use App\Controllers\CrabController;

/**
 * Budidaya › Cetak QR: label QR box untuk tab Cetak QR di halaman Budidaya (F-13, K-11).
 * Isi QR = https://<domain>/a/<kode box>; rute /a/<kode> membuka box di Beranda.
 *
 *   GET /crab/ajax/qr[?rack=<kode rak>]   label semua box, atau satu rak
 */
class Qr extends CrabController
{
    public function labels()
    {
        $rack = $this->request->getGet('rack');

        return $this->response->setJSON(['labels' => $this->pageData()->labels(is_string($rack) && $rack !== '' ? $rack : null)]);
    }
}
