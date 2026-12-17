<?php

declare(strict_types=1);

namespace App\Services\Crab\Sync\Handlers;

use App\Services\Crab\FieldEntryService;
use App\Services\Crab\Sync\SyncItem;

/** Kematian: payload {cycle_client_ref|apartment_code, cause, note?, disposal_method?, estimated_weight_g?}; box kembali kosong. */
final class MortalityHandler extends CycleHandler
{
    public const TARGET = 'crab_mortalities';

    public function handle(SyncItem $item): int
    {
        $p           = $item->payload;
        [$c, $batch] = $this->resolveCycle($p);
        $cause       = self::str($p, 'cause', 100);
        $flag        = self::closedFlag($batch, $item->capturedAt, false, $item->syncFlag);

        return (new FieldEntryService($this->user, $this->db))->death($c['apartment_code'], $cause, self::str($p, 'note', 150, false) ?? '', $item->capturedAt, [
            'sync_flag' => $flag, 'disposal_method' => self::str($p, 'disposal_method', 100, false), 'estimated_weight_g' => self::weight($p, 'estimated_weight_g', false),
        ] + $this->offline($item))['id'];
    }
}
