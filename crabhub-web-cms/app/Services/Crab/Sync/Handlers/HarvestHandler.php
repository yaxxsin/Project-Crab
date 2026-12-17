<?php

declare(strict_types=1);

namespace App\Services\Crab\Sync\Handlers;

use App\Services\Crab\HarvestService;
use App\Services\Crab\Sync\SyncItem;

/** Panen per ekor (F-22, F-25): payload {cycle_client_ref|apartment_code, weight_g, grade_code}; masuk header DRAFT. */
final class HarvestHandler extends CycleHandler
{
    public const TARGET = 'crab_harvest_lines';

    public function handle(SyncItem $item): int
    {
        $p           = $item->payload;
        [$c, $batch] = $this->resolveCycle($p);
        $weight      = self::weight($p, 'weight_g');
        $grade       = self::oneOf($p, 'grade_code', ['FI', 'BS', 'STI']);
        self::closedFlag($batch, $item->capturedAt, true, $item->syncFlag);

        return (new HarvestService($this->user, $this->db))->addLine($c, $weight, $grade, $item->capturedAt, $this->offline($item));
    }
}
