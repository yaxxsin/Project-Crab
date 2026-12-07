<?php

namespace App\Controllers\Crab\Ajax;

use App\Controllers\BaseController;
use App\Services\Crab\PageData;

/**
 * Kontrak data halaman web: tiap GET /crab/ajax/<halaman>?batch=<batch_num> mengembalikan kunci yang dipakai
 * public/assets/crab/js/<halaman>.js, diambil dari DB untuk tambak sesi (K-12).
 */
class Page extends BaseController
{
    /** Kunci data per halaman; disamakan dengan pemakaian di public/assets/crab/js/<halaman>.js. */
    private const PAGES = [
        'beranda'      => ['batches', 'apartments', 'alerts', 'tasksToday', 'feedStock', 'weightTrend'],
        'budidaya'     => ['batches', 'apartments'],
        'pakan'        => ['feedStock', 'purchases'], // stok gudang tambak, tidak per batch
        'analitik'     => ['batches'], // isi menunggu modul analitik (Fase 3 produk)
        'catatan'      => ['batches'], // isi menunggu sinkron aplikasi lapangan (plan mobile)
        'profil'       => ['farm', 'thresholds', 'workers', 'apartments'], // apartments: daftar rak untuk penugasan pekerja
        'rak'          => ['batches', 'apartments', 'workers', 'racks', 'lastBoxNo'],
        'penyesuaian'  => ['feedStock', 'stockAdjustments'],
        'input-manual' => ['batches', 'apartments', 'manualEntries', 'thresholds'],
        'peran'        => ['workers', 'responsibilities', 'menus', 'racks'], // racks: rak awal pekerja baru
    ];

    /** Topbar: pilihan batch + notifikasi; sidebar: jumlah entri sinkron yang perlu ditinjau (0 sampai sinkron aplikasi lapangan ada). */
    public function shell()
    {
        $data = $this->pageData();

        return $this->response->setJSON(['batches' => $data->batches(), 'alerts' => $data->alerts(), 'pendingReviews' => 0]);
    }

    /** Pencarian apartemen dari topbar di halaman mana pun. */
    public function apartments()
    {
        return $this->response->setJSON(['apartments' => $this->pageData()->apartments()]);
    }

    /** GET /crab/ajax/qr[?rack=]: label QR untuk tab Cetak QR (hak budidaya.qr). */
    public function qr()
    {
        $rack = $this->request->getGet('rack');

        return $this->response->setJSON(['labels' => $this->pageData()->labels(is_string($rack) && $rack !== '' ? $rack : null)]);
    }

    public function show(string $page)
    {
        $data = $this->pageData();
        $out  = [];
        foreach (self::PAGES[$page] as $key) {
            $out[$key] = $data->get($key);
        }

        return $this->response->setJSON($out);
    }

    private function pageData(): PageData
    {
        $user  = session('user');
        $batch = $this->request->getGet('batch');

        return new PageData($user['company_id'], $user['site_id'], is_string($batch) ? $batch : null);
    }
}
