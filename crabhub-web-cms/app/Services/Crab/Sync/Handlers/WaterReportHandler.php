<?php

declare(strict_types=1);

namespace App\Services\Crab\Sync\Handlers;

use App\Services\Crab\FieldEntryService;
use App\Services\Crab\Sync\SyncItem;

/** Laporan masalah air: payload {rack_code, issue, note?, batch_header_id?}; owner & manajer diberi tahu. */
final class WaterReportHandler extends BaseHandler
{
    public const TARGET = 'crab_water_reports';

    public function handle(SyncItem $item): int
    {
        $p       = $item->payload;
        $rack    = self::str($p, 'rack_code', 20);
        $issue   = self::str($p, 'issue', 255);
        $note    = self::str($p, 'note', 1000, false);
        $svc     = new FieldEntryService($this->user, $this->db);
        $batch   = ($p['batch_header_id'] ?? null) !== null ? $this->batch(self::id($p, 'batch_header_id')) : $this->activeBatchRow();

        return $svc->waterReport($batch, $rack, $issue, $note, $item->capturedAt, $this->offline($item));
    }

    private function activeBatchRow(): array
    {
        return $this->db->query(
            "SELECT * FROM crab_batch_headers_all WHERE company_id = ? AND site_id = ? AND document_status IN ('ACTIVE', 'HARVESTING') ORDER BY start_date DESC LIMIT 1",
            [$this->user['company_id'], $this->user['site_id']],
        )->getRowArray() ?? throw new \App\Services\Crab\RuleException('NO_ACTIVE_BATCH', 'Belum ada batch berjalan.');
    }
}
