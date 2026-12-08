<?php

namespace App\Controllers\Analitik;

use App\Controllers\CrabController;

/**
 * Analitik keuangan: HPP, FCR, SR, dan laba per box/batch (F-06, F-08), hanya owner (D-6).
 * Isinya baru ada di modul analitik (Fase 3 produk); sekarang hanya daftar batch.
 *
 *   GET /analitik             halaman
 *   GET /crab/ajax/analitik   data
 */
class Analitik extends CrabController
{
    protected string $page  = 'analitik';
    protected string $title = 'Analitik';

    protected array $dataKeys = ['batches'];
}
