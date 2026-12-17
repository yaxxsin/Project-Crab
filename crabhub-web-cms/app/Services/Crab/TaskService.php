<?php

declare(strict_types=1);

namespace App\Services\Crab;

/**
 * Tugas harian (PRD §8, F-15, F-20): dibuat penjadwal dari template tambak, dicentang & diselesaikan dari HP.
 * Semua query dibatasi tambak user (penjadwal memakai user SYSTEM per tambak).
 */
final class TaskService extends TenantService
{
    /** Header + line untuk tanggal itu; aman diulang (UNIQUE batch, template, due_date). @return int header baru */
    public function generate(string $date): int
    {
        return $this->tx(function () use ($date): int {
            $by  = $this->user['user_id'];
            $new = array_column($this->db->query(
                "INSERT INTO crab_task_headers (company_id, site_id, batch_header_id, template_id, due_date, due_time, created_by, last_updated_by)
                 SELECT b.company_id, b.site_id, b.batch_header_id, t.template_id, ?::date,
                        CASE WHEN t.category = 'FEEDING' THEN COALESCE(b.feed_time, t.due_time) ELSE t.due_time END, ?, ?
                 FROM crab_batch_headers_all b
                 JOIN crab_task_templates t ON t.company_id = b.company_id AND t.site_id = b.site_id AND t.enabled_flag
                 WHERE b.company_id = ? AND b.site_id = ? AND b.document_status IN ('ACTIVE', 'HARVESTING') AND b.start_date <= ?::date
                   AND (t.frequency = 'DAILY' OR (t.frequency = 'WEEKLY' AND EXTRACT(ISODOW FROM ?::date) = COALESCE(b.water_check_weekday, 1)))
                 ON CONFLICT (batch_header_id, template_id, due_date) DO NOTHING
                 RETURNING task_header_id",
                [$date, $by, $by, $this->user['company_id'], $this->user['site_id'], $date, $date],
            )->getResultArray(), 'task_header_id');
            if ($new === []) {
                return 0;
            }
            // PER_RACK = semua rak yang punya box di batch (termasuk karantina); CHECKLIST = butir template.
            $this->db->query(
                "INSERT INTO crab_task_lines (company_id, site_id, task_header_id, rack_id, step_key, created_by, last_updated_by)
                 SELECT h.company_id, h.site_id, h.task_header_id, r.rack_id, NULL, ?, ?
                 FROM crab_task_headers h JOIN crab_task_templates t USING (template_id)
                 JOIN LATERAL (SELECT DISTINCT a.rack_id FROM crab_batch_apartments ba JOIN crab_apartments a USING (apartment_id)
                               WHERE ba.batch_header_id = h.batch_header_id) r ON true
                 WHERE h.task_header_id IN ? AND t.subtask_scope = 'PER_RACK'
                 UNION ALL
                 SELECT h.company_id, h.site_id, h.task_header_id, NULL, left(s.item, 50), ?, ?
                 FROM crab_task_headers h JOIN crab_task_templates t USING (template_id)
                 CROSS JOIN LATERAL jsonb_array_elements_text(COALESCE(t.checklist_items, '[]'::jsonb)) WITH ORDINALITY s(item, n)
                 WHERE h.task_header_id IN ? AND t.subtask_scope = 'CHECKLIST'
                 ON CONFLICT DO NOTHING",
                [$by, $by, $new, $by, $by, $new],
            );

            return count($new);
        });
    }

    /** Tugas belum selesai yang lewat tanggal (atau hari ini setelah 23:55) → MISSED. @return int */
    public function markMissed(string $date, string $time): int
    {
        $this->db->query(
            "UPDATE crab_task_headers SET task_status = 'MISSED', last_update_date = CURRENT_TIMESTAMP, last_updated_by = ?
             WHERE company_id = ? AND site_id = ? AND task_status IN ('PENDING', 'IN_PROGRESS')
               AND (due_date < ?::date OR (due_date = ?::date AND ?::time >= '23:55'))",
            [$this->user['user_id'], $this->user['company_id'], $this->user['site_id'], $date, $date, $time],
        );

        return $this->db->affectedRows();
    }

    /** Siklus tumbuh yang mencapai hari ke-duration_days → READY_HARVEST + notifikasi owner/manajer. @return int */
    public function readyHarvest(string $date): int
    {
        $this->db->query(
            "UPDATE crab_cycles SET cycle_status = 'READY_HARVEST', last_update_date = CURRENT_TIMESTAMP, last_updated_by = ?
             WHERE company_id = ? AND site_id = ? AND cycle_status = 'GROWING' AND expected_harvest_date <= ?::date",
            [$this->user['user_id'], $this->user['company_id'], $this->user['site_id'], $date],
        );
        $n = $this->db->affectedRows();
        if ($n > 0) {
            (new NotificationService($this->user, $this->db))->notifyManagers('READY_HARVEST', "{$n} kepiting siap panen", "{$n} kepiting mencapai masa panen per {$date}.", null, null);
        }

        return $n;
    }

    /**
     * Centang satu sub-tugas. Sudah dicentang (oleh siapa pun) → id line yang ada, bukan error.
     *
     * @return int task_line_id
     */
    public function checkLine(int $taskId, ?string $rackCode, ?string $stepKey, string $capturedAt, array $offline): int
    {
        return $this->tx(function () use ($taskId, $rackCode, $stepKey, $capturedAt, $offline): int {
            $task = $this->task($taskId);
            $rack = $rackCode === null ? null : $this->rack($rackCode)['rack_id'];
            $line = $this->db->query(
                'SELECT task_line_id, done_at FROM crab_task_lines WHERE task_header_id = ? AND rack_id IS NOT DISTINCT FROM ? AND step_key IS NOT DISTINCT FROM ? FOR UPDATE',
                [$taskId, $rack, $stepKey],
            )->getRowArray() ?? throw new RuleException('TASK_LINE_NOT_FOUND', 'Sub-tugas tidak ditemukan.', 404);
            if ($line['done_at'] !== null) {
                return (int) $line['task_line_id'];
            }
            $this->db->table('crab_task_lines')->where('task_line_id', $line['task_line_id'])->update($this->touch([
                'done_at' => $capturedAt, 'done_by' => $this->user['user_id'], 'device_id' => $offline['device_id'] ?? null, 'client_reference_id' => $offline['client_reference_id'] ?? null,
            ]));
            if ($task['task_status'] === 'PENDING') {
                $this->db->table('crab_task_headers')->where('task_header_id', $taskId)->update($this->touch(['task_status' => 'IN_PROGRESS']));
            }

            return (int) $line['task_line_id'];
        });
    }

    /** Selesaikan tugas: semua sub-tugas dicentang, foto wajib bila template meminta. Tugas MISSED tercatat LATE. */
    public function complete(int $taskId, string $capturedAt, array $offline): int
    {
        return $this->tx(function () use ($taskId, $capturedAt, $offline): int {
            $task = $this->task($taskId);
            if ($task['task_status'] === 'DONE') {
                return $taskId;
            }
            if ($this->db->query('SELECT 1 FROM crab_task_lines WHERE task_header_id = ? AND done_at IS NULL LIMIT 1', [$taskId])->getRow()) {
                throw new RuleException('SUBTASKS_INCOMPLETE', 'Masih ada sub-tugas yang belum dicentang.', 422);
            }
            $photos = $this->db->query(
                "SELECT count(*) AS n, count(*) FILTER (WHERE upload_status = 'META_ONLY') AS pending FROM crab_evidences
                 WHERE company_id = ? AND site_id = ? AND source_doc_type = 'TASK' AND source_doc_id = ?",
                [$this->user['company_id'], $this->user['site_id'], $taskId],
            )->getRow();
            if ($task['requires_photo'] === 't' && (int) $photos->n === 0) {
                throw new RuleException('PHOTO_REQUIRED', "Tugas {$task['title']} wajib foto bukti.", 422);
            }
            $new = [
                'task_status' => 'DONE', 'completed_at' => $capturedAt, 'completed_by' => $this->user['user_id'], 'completion_client_ref' => $offline['client_reference_id'] ?? null,
                'evidence_pending' => (int) $photos->pending > 0, 'sync_flag' => $task['task_status'] === 'MISSED' ? 'LATE' : ($offline['sync_flag'] ?? 'OK'),
            ];
            $this->db->table('crab_task_headers')->where('task_header_id', $taskId)->update($this->touch($new));
            $this->audit('crab_task_headers', $taskId, 'UPDATE', ['task_status' => $task['task_status']], $new);

            return $taskId;
        });
    }

    private function task(int $id): array
    {
        return $this->db->query(
            'SELECT h.*, t.title, t.requires_photo FROM crab_task_headers h JOIN crab_task_templates t USING (template_id)
             WHERE h.task_header_id = ? AND h.company_id = ? AND h.site_id = ? FOR UPDATE OF h',
            [$id, $this->user['company_id'], $this->user['site_id']],
        )->getRowArray() ?? throw new RuleException('TASK_NOT_FOUND', 'Tugas tidak ditemukan.', 404);
    }
}
