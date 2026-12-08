<?php

namespace App\Controllers\Beranda;

use App\Controllers\CrabController;

/**
 * Beranda: KPI batch, peta box per rak, peringatan dini, tugas hari ini, stok pakan, tren bobot (F-07).
 *
 *   GET /beranda             halaman
 *   GET /crab/ajax/beranda   data
 */
class Beranda extends CrabController
{
    protected string $page  = 'beranda';
    protected string $title = 'Beranda';

    protected array $dataKeys = ['batches', 'apartments', 'alerts', 'tasksToday', 'feedStock', 'weightTrend'];
}
