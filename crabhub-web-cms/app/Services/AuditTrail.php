<?php

namespace App\Services;

/**
 * Jejak perubahan penting ke xxt_audit_trail (append-only, dijaga trigger DB).
 * Pelaku & tambak diambil dari sesi web; dari CLI (seeder, spark) kosong kecuali diberikan lewat $ctx.
 */
final class AuditTrail
{
    /**
     * @param array{user_id?: string, company_id?: string, site_id?: string} $ctx
     */
    public static function log(string $table, int|string|null $recordId, string $action, ?array $old = null, ?array $new = null, array $ctx = []): void
    {
        $user = is_cli() ? [] : (session('user') ?? []);

        db_connect()->table('xxt_audit_trail')->insert([
            'company_id' => $ctx['company_id'] ?? $user['company_id'] ?? null,
            'site_id'    => $ctx['site_id'] ?? $user['site_id'] ?? null,
            'table_name' => $table,
            'record_id'  => $recordId === null ? null : (string) $recordId,
            'action'     => $action,
            'old_values' => $old === null ? null : json_encode($old),
            'new_values' => $new === null ? null : json_encode($new),
            'user_id'    => $ctx['user_id'] ?? $user['user_id'] ?? null,
            'ip_address' => is_cli() ? null : service('request')->getIPAddress(),
        ]);
    }
}
