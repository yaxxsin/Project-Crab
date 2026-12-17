<?php

declare(strict_types=1);

namespace App\Services\Crab\Sync\Handlers;

use App\Services\Crab\FieldEntryService;
use App\Services\Crab\Sync\SyncItem;

/** Cek air mingguan (F-19): payload {rack_code, temperature_c, salinity_ppt, dissolved_oxygen, ph?, batch_header_id?}. */
final class WaterLogHandler extends BaseHandler
{
    public const TARGET = 'crab_water_quality_logs';

    public function handle(SyncItem $item): int
    {
        $p       = $item->payload;
        $offline = $this->offline($item);
        $batch   = null;
        if (($p['batch_header_id'] ?? null) !== null) {
            $batch                = $this->batch(self::id($p, 'batch_header_id'));
            $offline['sync_flag'] = self::closedFlag($batch, $item->capturedAt, false, $item->syncFlag);
        }

        return (new FieldEntryService($this->user, $this->db))->water(
            self::str($p, 'rack_code', 20),
            self::num($p, 'temperature_c', 0, 45),
            self::num($p, 'salinity_ppt', 0, 60),
            self::num($p, 'dissolved_oxygen', 0, 20),
            self::num($p, 'ph', 0, 14, false),
            $item->capturedAt,
            $offline,
            $batch,
        )['id'];
    }
}
