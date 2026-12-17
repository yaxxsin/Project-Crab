<?php

declare(strict_types=1);

namespace App\Services;

use CodeIgniter\Database\BaseConnection;

/**
 * Token mobile per perangkat (LLD §8, S-01): 32 byte acak, hanya hash SHA-256 yang disimpan di fnd_user_tokens,
 * berlaku 30 hari sejak dipakai terakhir (sliding), dicabut lewat revoked_at.
 */
final class ApiToken
{
    public const TTL_DAYS = 30;

    public function __construct(private ?BaseConnection $db = null)
    {
        $this->db ??= db_connect();
    }

    /** Token polos; hanya dikembalikan sekali ke perangkat. */
    public function issue(string $userId, string $deviceId): string
    {
        $token = bin2hex(random_bytes(32));
        $this->db->table('fnd_user_tokens')->insert([
            'user_id' => $userId, 'device_id' => $deviceId, 'token_hash' => hash('sha256', $token),
            'expires_at' => date('Y-m-d H:i:s', strtotime('+' . self::TTL_DAYS . ' days')), 'created_by' => $userId,
        ]);

        return $token;
    }

    /** @return array{token_id: int, user_id: string, device_id: string}|null token aktif; dipakai = masa berlaku diperpanjang */
    public function resolve(string $token): ?array
    {
        $row = $this->db->query(
            "UPDATE fnd_user_tokens SET last_used_at = CURRENT_TIMESTAMP, expires_at = CURRENT_TIMESTAMP + make_interval(days => ?)
             WHERE token_hash = ? AND revoked_at IS NULL AND expires_at > CURRENT_TIMESTAMP
             RETURNING token_id, user_id, device_id",
            [self::TTL_DAYS, hash('sha256', $token)],
        )->getRowArray();

        return $row === null ? null : ['token_id' => (int) $row['token_id'], 'user_id' => $row['user_id'], 'device_id' => $row['device_id']];
    }

    public function revoke(int $tokenId): void
    {
        $this->db->query('UPDATE fnd_user_tokens SET revoked_at = CURRENT_TIMESTAMP WHERE token_id = ? AND revoked_at IS NULL', [$tokenId]);
    }

    /** Akun dinonaktifkan: semua perangkatnya keluar (LLD §8). */
    public function revokeAll(string $userId): void
    {
        $this->db->query('UPDATE fnd_user_tokens SET revoked_at = CURRENT_TIMESTAMP WHERE user_id = ? AND revoked_at IS NULL', [$userId]);
    }
}
