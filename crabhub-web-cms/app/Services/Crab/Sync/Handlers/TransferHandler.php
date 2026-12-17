<?php

declare(strict_types=1);

namespace App\Services\Crab\Sync\Handlers;

use App\Services\Crab\FieldEntryService;
use App\Services\Crab\Sync\SyncItem;

/** Pindah ke/dari karantina (F-21): payload {cycle_client_ref|apartment_code, to_apartment_code, reason?}. */
final class TransferHandler extends CycleHandler
{
    public const TARGET = 'crab_apartment_transfers';

    public function handle(SyncItem $item): int
    {
        $p           = $item->payload;
        [$c, $batch] = $this->resolveCycle($p);
        $to          = self::str($p, 'to_apartment_code', 30);
        self::closedFlag($batch, $item->capturedAt, true, $item->syncFlag);

        return (new FieldEntryService($this->user, $this->db))->transfer($c['apartment_code'], $to, self::str($p, 'reason', 255, false), $item->capturedAt, $this->offline($item))['id'];
    }
}
