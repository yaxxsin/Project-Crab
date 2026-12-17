<?php

namespace App\Database\Seeds;

/**
 * DevSeeder tanpa data operasional contoh: tambak, gudang, akun contoh, jenis pakan (stok 0) & SOP bawaan.
 * Rak, box, batch, stok, dan catatan lapangan diisi sendiri lewat aplikasi.
 *
 *   php spark migrate:refresh --all -f && php spark db:seed DevEmptySeeder
 */
class DevEmptySeeder extends DevSeeder
{
    protected bool $sampleData = false;
}
