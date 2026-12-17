<?php

declare(strict_types=1);

namespace App\Services\Crab;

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
}
