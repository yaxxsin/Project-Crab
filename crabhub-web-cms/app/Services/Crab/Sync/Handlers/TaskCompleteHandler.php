<?php

declare(strict_types=1);

namespace App\Services\Crab\Sync\Handlers;

use App\Services\Crab\Sync\SyncItem;
use App\Services\Crab\TaskService;

/** Selesaikan tugas: payload {task_header_id}; foto bukti dikirim lebih dulu (evidence_meta di urutan sync). */
final class TaskCompleteHandler extends BaseHandler
{
    public const TARGET = 'crab_task_headers';

    public function handle(SyncItem $item): int
    {
        return (new TaskService($this->user, $this->db))->complete(self::id($item->payload, 'task_header_id'), $item->capturedAt, $this->offline($item));
    }
}
