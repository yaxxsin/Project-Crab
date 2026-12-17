<?php

declare(strict_types=1);

namespace App\Services\Crab\Sync\Handlers;

use App\Services\Crab\FeedingService;
use App\Services\Crab\Sync\SyncItem;

/** Beri pakan per rak (F-17): payload {batch_header_id, rack_code, item_id, qty_kg}; satu per rak per hari. */
final class FeedingHandler extends BaseHandler
{
    public const TARGET = 'crab_feeding_lines';

    public function handle(SyncItem $item): int
    {
        return $this->run($item, null);
    }

    /** Owner menerima (ganti) atau menggabung bentrok FEEDING_DUPLICATE dari Catatan › Tinjau. */
    public function replace(SyncItem $item, bool $merge): int
    {
        return $this->run($item, $merge);
    }

    private function run(SyncItem $item, ?bool $merge): int
    {
        $p     = $item->payload;
        $batch = $this->batch(self::id($p, 'batch_header_id'));
        $rack  = self::str($p, 'rack_code', 20);
        $feed  = self::id($p, 'item_id');
        $qty   = self::num($p, 'qty_kg', 0.001, 1000);
        self::closedFlag($batch, $item->capturedAt, true, $item->syncFlag);

        $svc = new FeedingService($this->user, $this->db);

        return $merge === null
            ? $svc->feed($batch, $rack, $feed, $qty, $item->capturedAt, $this->offline($item))
            : $svc->replace($batch, $rack, $feed, $qty, $item->capturedAt, $this->offline($item), $merge);
    }
}
