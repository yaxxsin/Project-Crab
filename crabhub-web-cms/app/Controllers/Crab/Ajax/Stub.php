<?php

namespace App\Controllers\Crab\Ajax;

use App\Controllers\BaseController;

/**
 * Kontrak data halaman web (frontend-first). Tiap GET mengembalikan potongan data yang dipakai satu halaman.
 * shortcut: semua dibaca dari app/Data/stub/data.json (data contoh mockup); tahap backend mengganti tiap method dengan query/service nyata.
 */
class Stub extends BaseController
{
    /** Kunci data per halaman; disamakan dengan pemakaian di public/assets/crab/js/<halaman>.js. */
    private const PAGES = [
        'beranda'  => ['batches', 'apartments', 'alerts', 'tasksToday', 'feedStock'],
        'budidaya' => ['batches', 'apartments'],
        'pakan'    => ['batches', 'feedStock'],
        'analitik' => ['batches', 'apartments', 'costs'],
        'catatan'  => ['batches', 'conflicts', 'photos', 'activity'],
        'profil'   => ['farm', 'workers', 'apartments'], // apartments: daftar rak untuk penugasan pekerja
        // Fase 3: data tambahan tiap sub-halaman ada di app/Data/stub/page-<halaman>.json
        'rak'          => ['batches', 'apartments', 'workers', 'racks'],
        'penyesuaian'  => ['batches', 'feedStock', 'stockAdjustments'],
        'input-manual' => ['batches', 'apartments', 'manualEntries'],
        'peran'        => ['workers', 'responsibilities', 'menus'],
    ];

    /** Topbar: pilihan batch + notifikasi; sidebar: jumlah entri sinkron yang perlu ditinjau. */
    public function shell()
    {
        $data = $this->data();
        $pending = count(array_filter($data['conflicts'], static fn (array $c): bool => $c['status'] === 'baru'));

        return $this->response->setJSON([
            'batches'        => $data['batches'],
            'alerts'         => $data['alerts'],
            'pendingReviews' => $pending,
        ]);
    }

    /** Pencarian apartemen dari topbar di halaman mana pun. */
    public function apartments()
    {
        return $this->json(['apartments']);
    }

    public function page(string $page)
    {
        return $this->json(self::PAGES[$page]);
    }

    private function json(array $keys)
    {
        return $this->response->setJSON(array_intersect_key($this->data(), array_flip($keys)));
    }

    private function data(): array
    {
        $data = json_decode(file_get_contents(APPPATH . 'Data/stub/data.json'), true);
        foreach (glob(APPPATH . 'Data/stub/page-*.json') as $file) {
            $data += json_decode(file_get_contents($file), true);
        }

        return $data;
    }
}
