<?php

declare(strict_types=1);

namespace App\Services\Crab\Sync\Handlers;

use App\Services\Crab\FeedingService;
use App\Services\Crab\Sync\SyncItem;

/** Ambil pakan (F-16): payload {batch_header_id, lines: [{item_id, qty}] (1–20 baris)}. */
final class StockTransferHandler extends BaseHandler
{
    public const TARGET = 'crab_stock_transfer_headers';

    public function handle(SyncItem $item): int
    {
        $p     = $item->payload;
        $batch = $this->batch(self::id($p, 'batch_header_id'));
        $raw   = $p['lines'] ?? null;
        if (! is_array($raw) || ! array_is_list($raw) || $raw === [] || count($raw) > 20) {
            self::invalid('lines', 'lines wajib berisi 1–20 baris.');
        }
        $lines = array_map(static fn (mixed $l): array => is_array($l)
            ? ['item_id' => self::id($l, 'item_id'), 'qty' => self::num($l, 'qty', 0.001, 10000)]
            : self::invalid('lines', 'Baris pakan tidak valid.'), $raw);
        self::closedFlag($batch, $item->capturedAt, true, $item->syncFlag);

        return (new FeedingService($this->user, $this->db))->takeFeed($batch, $lines, $item->capturedAt, $this->offline($item));
    }
}
