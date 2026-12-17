<?php

declare(strict_types=1);

namespace App\Services\Crab\Sync;

/** Satu transaksi kiriman HP yang sudah lolos validasi bentuk (LLD §6.2). syncFlag 'LATE' = jam perangkat menyimpang > 10 menit. */
final readonly class SyncItem
{
    public function __construct(
        public string $clientRef,
        public string $kind,
        public int $schemaVersion,
        public string $capturedAt,
        public array $payload,
        public string $syncFlag = 'OK',
    ) {
    }
}
