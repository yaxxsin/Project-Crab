<?php

declare(strict_types=1);

namespace App\Services\Crab\Sync\Handlers;

use App\Services\Crab\FieldEntryService;
use App\Services\Crab\Sync\SyncItem;

/** Tebar bibit (F-14): payload {apartment_code, initial_weight_g, seed_grade?, seed_source?, batch_header_id?, qr_scanned?}. */
final class StockingHandler extends BaseHandler
{
    public const TARGET = 'crab_stockings';

    public function handle(SyncItem $item): int
    {
        $p = $item->payload;

        return (new FieldEntryService($this->user, $this->db))->stock(
            self::str($p, 'apartment_code', 30),
            self::weight($p, 'initial_weight_g'),
            null,
            $item->capturedAt,
            $this->offline($item) + [
                'seed_grade'      => self::oneOf($p, 'seed_grade', ['FI', 'BS', 'STI'], false),
                'seed_source'     => self::str($p, 'seed_source', 150, false),
                'batch_header_id' => self::id($p, 'batch_header_id', false),
                'qr_scanned'      => ($p['qr_scanned'] ?? false) === true,
            ],
        )['stocking_id'];
    }
}
