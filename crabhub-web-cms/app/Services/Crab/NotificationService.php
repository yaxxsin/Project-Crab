<?php

declare(strict_types=1);

namespace App\Services\Crab;

use App\Services\Push\PushDriver;

/**
 * Notifikasi in-app per user (crab_notifications, PRD §10.5). push_status PENDING = dikirim driver push nanti (FCM).
 * Penerima = user aktif tambak ini dengan peran yang diminta.
 */
final class NotificationService extends TenantService
{
    /** @param list<string> $responsibilities mis. ['CRAB_OWNER', 'CRAB_MANAGER'] @return int jumlah notifikasi dibuat */
    public function notifyRoles(array $responsibilities, string $type, string $title, string $message, ?string $refType, ?int $refId): int
    {
        if ($responsibilities === []) {
            return 0;
        }
        $marks = implode(', ', array_fill(0, count($responsibilities), '?'));

        return $this->db->query(
            "INSERT INTO crab_notifications (company_id, site_id, user_id, notif_type, title, message, ref_doc_type, ref_doc_id, created_by, last_updated_by)
             SELECT o.company_id, o.site_id, u.user_id, ?, ?, ?, ?, ?, ?, ?
             FROM fnd_user u
             JOIN fnd_user_org o ON o.user_id = u.user_id AND o.enabled_flag AND o.company_id = ? AND o.site_id = ?
             JOIN fnd_resp_groups g ON g.user_id = u.user_id AND g.end_date IS NULL AND g.responsibility_id IN ({$marks})
             WHERE u.enabled_flag",
            [$type, mb_substr($title, 0, 150), $message, $refType, $refId, $this->user['user_id'], $this->user['user_id'],
                $this->user['company_id'], $this->user['site_id'], ...$responsibilities],
        ) ? $this->db->affectedRows() : 0;
    }

    /** Pemilik & manajer tambak. */
    public function notifyManagers(string $type, string $title, string $message, ?string $refType, ?int $refId): int
    {
        return $this->notifyRoles(['CRAB_OWNER', 'CRAB_MANAGER'], $type, $title, $message, $refType, $refId);
    }

    /** Kirim notifikasi PENDING tambak ini ke perangkat terakhir user; tanpa token FCM → SKIPPED. @return int terkirim */
    public function sendPending(PushDriver $driver, int $limit = 200): int
    {
        $rows = $this->db->query(
            "SELECT n.notification_id, n.title, n.message, n.notif_type, n.ref_doc_type, n.ref_doc_id,
                    (SELECT d.fcm_token FROM crab_device_registrations d WHERE d.user_id = n.user_id AND d.fcm_token IS NOT NULL
                     ORDER BY d.last_update_date DESC LIMIT 1) AS token
             FROM crab_notifications n WHERE n.company_id = ? AND n.site_id = ? AND n.push_status = 'PENDING' ORDER BY n.notification_id LIMIT ?",
            [$this->user['company_id'], $this->user['site_id'], $limit],
        )->getResultArray();
        $sent = 0;
        foreach ($rows as $n) {
            $status = $n['token'] === null ? 'SKIPPED'
                : ($driver->send($n['token'], $n['title'], $n['message'], ['type' => $n['notif_type'], 'ref_doc_type' => $n['ref_doc_type'], 'ref_doc_id' => $n['ref_doc_id']]) ? 'SENT' : 'FAILED');
            $this->db->table('crab_notifications')->where('notification_id', $n['notification_id'])->update(['push_status' => $status, 'last_update_date' => date('Y-m-d H:i:s')]);
            $sent += $status === 'SENT' ? 1 : 0;
        }

        return $sent;
    }

    /**
     * Pengingat tugas (LLD §7): tugas PENDING hari ini yang lewat due_time + 30 menit → satu TASK_REMINDER per tugas per hari
     * untuk tiap pekerja tambak. @return int notifikasi baru
     */
    public function remindTasks(string $date, string $time): int
    {
        $this->db->query(
            "INSERT INTO crab_notifications (company_id, site_id, user_id, notif_type, title, message, ref_doc_type, ref_doc_id, created_by, last_updated_by)
             SELECT h.company_id, h.site_id, o.user_id, 'TASK_REMINDER', 'Tugas belum dikerjakan: ' || t.title,
                    t.title || ' dijadwalkan pukul ' || to_char(h.due_time, 'HH24:MI') || '.', 'TASK', h.task_header_id, ?, ?
             FROM crab_task_headers h JOIN crab_task_templates t USING (template_id)
             JOIN fnd_user_org o ON o.company_id = h.company_id AND o.site_id = h.site_id AND o.enabled_flag
             JOIN fnd_resp_groups g ON g.user_id = o.user_id AND g.end_date IS NULL AND g.responsibility_id = 'CRAB_WORKER'
             JOIN fnd_user u ON u.user_id = o.user_id AND u.enabled_flag
             WHERE h.company_id = ? AND h.site_id = ? AND h.due_date = ?::date AND h.task_status = 'PENDING'
               AND h.due_time IS NOT NULL AND h.due_time + interval '30 minutes' <= ?::time
               AND NOT EXISTS (SELECT 1 FROM crab_notifications x WHERE x.notif_type = 'TASK_REMINDER' AND x.ref_doc_type = 'TASK'
                               AND x.ref_doc_id = h.task_header_id AND x.user_id = o.user_id)",
            [$this->user['user_id'], $this->user['user_id'], $this->user['company_id'], $this->user['site_id'], $date, $time],
        );

        return $this->db->affectedRows();
    }

    /**
     * Stok gudang virtual batch berjalan < 2 hari pemakaian (rata-rata 7 hari terakhir) → SYSTEM "Stok pakan batch menipis"
     * ke owner & manajer, satu per item per hari. @return int item yang diperingatkan
     */
    public function alertLowVirtualStock(string $date): int
    {
        $low = $this->db->query(
            "SELECT i.item_id, i.item_name, q.onhand_qty, u.daily, b.batch_num
             FROM crab_batch_headers_all b
             JOIN LATERAL (SELECT t.item_id, sum(-t.transaction_qty) / 7 AS daily FROM mtl_inventory_transactions t
                           WHERE t.company_id = b.company_id AND t.warehouse_id = b.virtual_warehouse_id AND t.transaction_type = 'CRAB_FEED_USAGE'
                             AND t.transaction_date >= ?::date - 7 GROUP BY t.item_id) u ON true
             JOIN mtl_items_all i ON i.item_id = u.item_id
             LEFT JOIN mtl_onhand_quantities q ON q.company_id = b.company_id AND q.warehouse_id = b.virtual_warehouse_id AND q.item_id = u.item_id
             WHERE b.company_id = ? AND b.site_id = ? AND b.document_status IN ('ACTIVE', 'HARVESTING')
               AND u.daily > 0 AND COALESCE(q.onhand_qty, 0) < 2 * u.daily
               AND NOT EXISTS (SELECT 1 FROM crab_notifications x WHERE x.company_id = b.company_id AND x.site_id = b.site_id AND x.notif_type = 'SYSTEM'
                               AND x.ref_doc_type = 'ITEM' AND x.ref_doc_id = u.item_id AND x.creation_date::date = ?::date)",
            [$date, $this->user['company_id'], $this->user['site_id'], $date],
        )->getResultArray();
        foreach ($low as $r) {
            $this->notifyManagers('SYSTEM', 'Stok pakan batch menipis', sprintf('%s di batch %s tinggal %s kg (pemakaian ±%s kg/hari). Ambil pakan dari gudang tambak.',
                $r['item_name'], $r['batch_num'], round((float) $r['onhand_qty'], 2), round((float) $r['daily'], 2)), 'ITEM', (int) $r['item_id']);
        }

        return count($low);
    }
}
