<?php

declare(strict_types=1);

namespace App\Services\Crab\Sync\Handlers;

use App\Services\Crab\Sync\SyncItem;
use App\Services\Crab\TaskService;

/** Centang sub-tugas: payload {task_header_id, rack_code? | step_key?}; dua pekerja mencentang line sama → satu baris. */
final class TaskLineHandler extends BaseHandler
{
    public const TARGET = 'crab_task_lines';

    public function handle(SyncItem $item): int
    {
        $p    = $item->payload;
        $rack = self::str($p, 'rack_code', 20, false);
        $step = self::str($p, 'step_key', 50, false);
        if (($rack === null) === ($step === null)) {
            self::invalid('rack_code', 'Isi rack_code atau step_key (salah satu).');
        }

        return (new TaskService($this->user, $this->db))->checkLine(self::id($p, 'task_header_id'), $rack, $step, $item->capturedAt, $this->offline($item));
    }
}
