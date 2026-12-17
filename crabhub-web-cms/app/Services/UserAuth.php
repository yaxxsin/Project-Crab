<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use DomainException;

/**
 * Verifikasi akun fnd_user (LLD §8): password_verify, lockout 15 menit setelah 10 gagal, akun nonaktif, peran & tambak.
 * Dipakai login web sekarang dan login mobile nanti (kanal yang boleh dipakai dicek pemanggil).
 */
final class UserAuth
{
    public const MAX_FAILED   = 10;
    public const LOCK_MINUTES = 15;

    /** Responsibility => peran singkat yang dipakai UI web & MenuAccess. */
    public const ROLE = ['CRAB_OWNER' => 'owner', 'CRAB_MANAGER' => 'manager', 'CRAB_WORKER' => 'worker'];

    private static ?string $dummyHash = null;

    public function __construct(private ?BaseConnection $db = null)
    {
        $this->db ??= db_connect();
    }

    public static function hash(string $password): string
    {
        return password_hash($password, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT);
    }

    /**
     * @return array data sesi user (lihat sessionUser())
     *
     * @throws DomainException INVALID_CREDENTIALS | ACCOUNT_LOCKED | ACCOUNT_DISABLED | NO_ACCESS
     */
    public function attempt(string $email, string $password): array
    {
        $u = $this->db->query(
            'SELECT user_id, user_password, locked_until > CURRENT_TIMESTAMP AS locked FROM fnd_user WHERE email_address = ?',
            [strtolower(trim($email))],
        )->getRow();

        if ($u === null) {
            password_verify($password, self::$dummyHash ??= self::hash('crabhub')); // waktu respons sama dengan email terdaftar

            throw new DomainException('INVALID_CREDENTIALS');
        }
        if ($u->locked === 't') {
            throw new DomainException('ACCOUNT_LOCKED');
        }
        if (! password_verify($password, $u->user_password)) {
            // Gagal ke-10 mengunci akun dan memulai hitungan baru.
            $this->db->query(
                'UPDATE fnd_user SET
                    locked_until = CASE WHEN failed_login_count + 1 >= ? THEN CURRENT_TIMESTAMP + make_interval(mins => ?) ELSE locked_until END,
                    failed_login_count = CASE WHEN failed_login_count + 1 >= ? THEN 0 ELSE failed_login_count + 1 END
                 WHERE user_id = ?',
                [self::MAX_FAILED, self::LOCK_MINUTES, self::MAX_FAILED, $u->user_id],
            );

            throw new DomainException('INVALID_CREDENTIALS');
        }

        $this->db->query('UPDATE fnd_user SET failed_login_count = 0, locked_until = NULL, last_login_at = CURRENT_TIMESTAMP WHERE user_id = ?', [$u->user_id]);
        if (password_needs_rehash($u->user_password, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT)) {
            $this->db->query('UPDATE fnd_user SET user_password = ? WHERE user_id = ?', [self::hash($password), $u->user_id]);
        }

        $user = $this->sessionUser($u->user_id);
        if ($user === null) {
            $enabled = $this->db->query('SELECT enabled_flag FROM fnd_user WHERE user_id = ?', [$u->user_id])->getRow()->enabled_flag;

            throw new DomainException($enabled === 't' ? 'NO_ACCESS' : 'ACCOUNT_DISABLED');
        }

        return $user;
    }

    /**
     * Data sesi untuk akun yang masih boleh masuk: aktif, punya satu peran aktif, dan terhubung ke tambak (K-12: tambak
     * pertama). Null bila salah satunya tidak terpenuhi. Dipanggil ulang tiap request oleh WebAuthFilter.
     *
     * @return array{user_id: string, email: string, name: string, initials: string, role: string, roleLabel: string,
     *     responsibility_id: string, company_id: string, site_id: string, farm: string}|null
     */
    public function sessionUser(string $userId): ?array
    {
        $r = $this->db->query(
            'SELECT u.user_id, u.user_name, u.email_address, g.responsibility_id, r.responsibility_name, o.company_id, o.site_id, ou.site_name, ou.quarantine_min_ratio
             FROM fnd_user u
             JOIN fnd_resp_groups g ON g.user_id = u.user_id AND g.end_date IS NULL AND g.start_date <= CURRENT_DATE
             JOIN fnd_responsibility r ON r.responsibility_id = g.responsibility_id AND r.enabled_flag
             JOIN LATERAL (SELECT company_id, site_id FROM fnd_user_org
                           WHERE user_id = u.user_id AND enabled_flag ORDER BY id LIMIT 1) o ON true
             LEFT JOIN hr_organization_units ou ON ou.company_id = o.company_id AND ou.site_id = o.site_id
             WHERE u.user_id = ? AND u.enabled_flag',
            [$userId],
        )->getRow();

        if ($r === null || ! isset(self::ROLE[$r->responsibility_id])) {
            return null;
        }
        $words = preg_split('/\s+/', trim($r->user_name));

        return [
            'user_id'           => $r->user_id,
            'email'             => $r->email_address,
            'name'              => $r->user_name,
            'initials'          => mb_strtoupper(mb_substr($words[0], 0, 1) . mb_substr($words[1] ?? '', 0, 1)),
            'role'              => self::ROLE[$r->responsibility_id],
            'roleLabel'         => $r->responsibility_name,
            'responsibility_id' => $r->responsibility_id,
            'company_id'        => $r->company_id,
            'site_id'           => $r->site_id,
            'farm'              => $r->site_name ?? '',
            'quarantineRatio'   => (float) $r->quarantine_min_ratio,
        ];
    }
}
