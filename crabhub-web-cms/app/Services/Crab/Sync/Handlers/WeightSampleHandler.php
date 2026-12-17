<?php

declare(strict_types=1);

namespace App\Services\Crab\Sync\Handlers;

use App\Services\Crab\FieldEntryService;
use App\Services\Crab\Sync\SyncItem;

/** Bobot sampel: payload {cycle_client_ref|apartment_code, weight_g}. Satu per kepiting per hari (WEIGHT_EXISTS). */
final class WeightSampleHandler extends CycleHandler
{
    public const TARGET = 'crab_weight_samples';

    public function handle(SyncItem $item): int
    {
        [$c, $batch] = $this->resolveCycle($item->payload);
        $weight      = self::weight($item->payload, 'weight_g');
        $flag        = self::closedFlag($batch, $item->capturedAt, false, $item->syncFlag);

        return (new FieldEntryService($this->user, $this->db))->weigh($c['apartment_code'], $weight, $item->capturedAt, ['sync_flag' => $flag] + $this->offline($item))['id'];
    }
}
