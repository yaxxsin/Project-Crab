<?php

namespace App\Controllers\Catatan;

use App\Controllers\CrabController;

/**
 * Catatan › Tinjau & bukti: entri sinkron yang perlu ditinjau, foto bukti, aktivitas pekerja (F-12, F-17).
 * Isinya baru ada setelah sinkron aplikasi lapangan (plan mobile); sekarang hanya daftar batch.
 *
 *   GET /catatan             halaman
 *   GET /crab/ajax/catatan   data
 */
class Tinjau extends CrabController
{
    protected string $page  = 'catatan';
    protected string $title = 'Catatan';

    protected array $dataKeys = ['batches'];
}
