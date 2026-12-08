<?php

namespace App\Controllers;

/**
 * Bagian layout yang sama di semua halaman (cukup login, tanpa hak menu khusus).
 *
 *   GET /crab/ajax/shell        topbar: pilihan batch + peringatan; sidebar: jumlah entri sinkron yang perlu ditinjau
 *   GET /crab/ajax/apartments   pencarian kode box dari topbar
 */
class Shell extends CrabController
{
    public function topbar()
    {
        $data = $this->pageData();

        // pendingReviews tetap 0 sampai sinkron aplikasi lapangan ada (plan mobile).
        return $this->response->setJSON(['batches' => $data->batches(), 'alerts' => $data->alerts(), 'pendingReviews' => 0]);
    }

    public function search()
    {
        return $this->response->setJSON(['apartments' => $this->pageData()->apartments()]);
    }
}
