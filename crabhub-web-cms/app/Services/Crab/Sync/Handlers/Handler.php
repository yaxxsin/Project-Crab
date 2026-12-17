<?php

declare(strict_types=1);

namespace App\Services\Crab\Sync\Handlers;

use App\Services\Crab\Sync\SyncItem;
use CodeIgniter\Database\BaseConnection;

/**
 * Satu jenis transaksi mobile. Dipakai endpoint tunggal dan offline-sync (LLD §5.2); konstruktor (array $user, BaseConnection $db).
 * Konstanta TARGET = tabel tujuan; bila tabel itu punya client_reference_id, kiriman ulang yang log-nya hilang tetap DUPLICATE.
 */
interface Handler
{
    /**
     * @return int id baris tujuan (target_id)
     *
     * @throws \App\Services\Crab\RuleException aturan bisnis (FAILED, atau CONFLICT untuk kode di SyncService::CONFLICT_CODES)
     * @throws \App\Services\Crab\Sync\RetryLater rujukan offline belum ada
     */
    public function handle(SyncItem $item): int;
}
