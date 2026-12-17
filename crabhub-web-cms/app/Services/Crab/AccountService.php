<?php

namespace App\Services\Crab;

use App\Services\ApiToken;
use App\Services\UserAuth;

/**
 * Kelola akun tambak (hak profil.akun): tambah pengguna, aktif/nonaktif akun, penugasan rak pekerja, ganti peran.
 * Hanya akun yang terdaftar di tambak sesi (fnd_user_org) yang bisa disentuh (K-12).
 */
final class AccountService extends TenantService
{
    private const WORKER = 'CRAB_WORKER';
    private const OWNER  = 'CRAB_OWNER';
    public const WEB     = ['CRAB_OWNER', 'CRAB_MANAGER'];

    /**
     * Pengguna baru dengan email + kata sandi awal dari owner: owner/manajer masuk web, pekerja masuk aplikasi mobile.
     * Email unik di semua tambak. Rak pekerja opsional (tambak baru belum punya rak; bisa diatur di Tambak & pekerja).
     */
    public function addAccount(string $name, string $email, string $role, string $password, string $rackCode = ''): array
    {
        return $this->tx(function () use ($name, $email, $role, $password, $rackCode): array {
            $this->lock();
            if (! isset(UserAuth::ROLE[$role])) {
                throw new RuleException('VALIDATION', 'Peran tidak dikenal.', 422, ['role' => 'Pilih peran.']);
            }
            if ($this->db->query('SELECT 1 FROM fnd_user WHERE email_address = ?', [$email])->getRow()) {
                throw new RuleException('EMAIL_EXISTS', 'Email sudah dipakai akun lain.', 422, ['email' => 'Email sudah dipakai akun lain.']);
            }
            $rack = $role === self::WORKER && $rackCode !== '' ? $this->rack($rackCode) : null;
            $id   = $this->newUser($name, $role, ['email_address' => $email, 'user_password' => UserAuth::hash($password)]);
            if ($rack !== null) {
                $this->db->table('crab_rack_assignments')->insert($this->row(['rack_id' => $rack['rack_id'], 'user_id' => $id]));
            }
            $this->audit('fnd_user', $id, 'INSERT', null, ['user_name' => $name, 'email_address' => $email, 'responsibility_id' => $role, 'rack' => $rack['rack_code'] ?? null]);

            return ['id' => $id, 'name' => $name];
        });
    }

    /** Nonaktif = tidak bisa masuk lagi (UserAuth membaca enabled_flag tiap request); riwayat tetap. Tambak selalu punya ≥ 1 owner aktif. */
    public function setActive(string $userId, bool $active): array
    {
        return $this->tx(function () use ($userId, $active): array {
            $this->lock(); // dua owner saling menonaktifkan bersamaan tidak boleh lolos keduanya
            $w = $this->account($userId);
            if (! $active && $w['user_id'] === $this->user['user_id']) {
                throw new RuleException('SELF_ACTIVE', 'Akun Anda sendiri tidak bisa dinonaktifkan.');
            }
            if (! $active && $w['responsibility_id'] === self::OWNER) {
                $this->keepOwner($w['user_id']);
            }
            $this->db->table('fnd_user')->where('user_id', $w['user_id'])->update($this->touch(['enabled_flag' => $active, 'disabled_at' => $active ? null : date('Y-m-d H:i:s')]));
            $this->audit('fnd_user', $w['user_id'], 'UPDATE', ['enabled_flag' => $w['enabled_flag'] === 't'], ['enabled_flag' => $active]);
            if (! $active) {
                (new ApiToken($this->db))->revokeAll($w['user_id']); // HP pekerja ikut keluar (LLD §8)
            }

            return ['name' => $w['user_name'], 'active' => $active];
        });
    }

    /** Ganti seluruh rak tanggung jawab pekerja; penugasan lama diakhiri hari ini, yang baru mulai hari ini. */
    public function setRacks(string $userId, array $codes): array
    {
        return $this->tx(function () use ($userId, $codes): array {
            $w    = $this->worker($userId);
            $want = array_column(array_map(fn (string $c): array => $this->rack($c), array_unique($codes)), 'rack_code', 'rack_id');
            $have = array_column($this->db->query(
                'SELECT ra.rack_id FROM crab_rack_assignments ra JOIN crab_racks r ON r.rack_id = ra.rack_id
                 WHERE ra.user_id = ? AND ra.end_date IS NULL AND r.company_id = ? AND r.site_id = ? FOR UPDATE OF ra',
                [$w['user_id'], $this->user['company_id'], $this->user['site_id']],
            )->getResultArray(), 'rack_id');
            $drop = array_diff($have, array_keys($want));
            if ($drop !== []) {
                $this->db->table('crab_rack_assignments')->where('user_id', $w['user_id'])->where('end_date', null)->whereIn('rack_id', $drop)->update($this->touch(['end_date' => date('Y-m-d')]));
            }
            foreach (array_diff(array_keys($want), $have) as $rackId) {
                $this->db->table('crab_rack_assignments')->insert($this->row(['rack_id' => $rackId, 'user_id' => $w['user_id']]));
            }
            $this->audit('crab_rack_assignments', $w['user_id'], 'UPDATE', null, ['racks' => array_values($want)]);

            return ['name' => $w['user_name'], 'racks' => array_values($want)];
        });
    }

    /** Satu peran aktif per akun: baris lama diakhiri, baris baru dimulai hari ini. Tambak selalu punya ≥ 1 owner. */
    public function changeRole(string $userId, string $responsibility): array
    {
        return $this->tx(function () use ($userId, $responsibility): array {
            $this->lock();
            $u = $this->account($userId);
            if (! isset(UserAuth::ROLE[$responsibility])) {
                throw new RuleException('VALIDATION', 'Peran tidak dikenal.', 422);
            }
            if ($u['responsibility_id'] === $responsibility) {
                return ['name' => $u['user_name'], 'role' => $responsibility];
            }
            if ($u['user_id'] === $this->user['user_id']) {
                throw new RuleException('SELF_ROLE', 'Peran akun Anda sendiri tidak bisa diubah dari sini.');
            }
            if ($u['responsibility_id'] === self::OWNER) {
                $this->keepOwner($u['user_id']);
            }
            if (in_array($responsibility, self::WEB, true) && $u['email_address'] === null) {
                throw new RuleException('NO_LOGIN', "{$u['user_name']} belum punya email untuk masuk web. Tambahkan sebagai akun web baru.");
            }
            $by = ['last_updated_by' => $this->user['user_id']];
            $this->db->table('fnd_resp_groups')->where('user_id', $u['user_id'])->where('end_date', null)->update(['end_date' => date('Y-m-d'), 'last_update_date' => date('Y-m-d H:i:s')] + $by);
            $this->db->table('fnd_resp_groups')->insert(['user_id' => $u['user_id'], 'responsibility_id' => $responsibility, 'created_by' => $this->user['user_id']] + $by);
            $this->audit('fnd_resp_groups', $u['user_id'], 'UPDATE', ['responsibility_id' => $u['responsibility_id']], ['responsibility_id' => $responsibility]);

            return ['name' => $u['user_name'], 'role' => $responsibility];
        });
    }

    /** user_id dari kata pertama nama (BUDI, BUDI2, …) + peran, tambak & gudang sesi. */
    private function newUser(string $name, string $role, array $extra): string
    {
        $base = substr(preg_replace('/[^A-Z0-9]/', '', strtoupper(explode(' ', $name)[0])) ?: 'PENGGUNA', 0, 20);
        $id   = $base;
        for ($n = 2; $this->db->query('SELECT 1 FROM fnd_user WHERE upper(user_id) = ?', [$id])->getRow(); $n++) {
            $id = $base . $n;
        }
        $by = ['created_by' => $this->user['user_id'], 'last_updated_by' => $this->user['user_id']];
        $this->db->table('fnd_user')->insert(['user_id' => $id, 'user_name' => $name] + $extra + $by);
        $this->db->table('fnd_resp_groups')->insert(['user_id' => $id, 'responsibility_id' => $role] + $by);
        $this->db->table('fnd_user_org')->insert(['user_id' => $id, 'company_id' => $this->user['company_id'], 'site_id' => $this->user['site_id']] + $by);
        $this->db->table('fnd_user_io')->insert(['user_id' => $id, 'company_id' => $this->user['company_id'], 'warehouse_id' => $this->warehouse()] + $by);

        return $id;
    }

    /** Owner lain yang masih aktif harus ada sebelum owner ini diturunkan atau dinonaktifkan. */
    private function keepOwner(string $userId): void
    {
        if (! $this->db->query(
            'SELECT 1 FROM fnd_resp_groups g JOIN fnd_user u ON u.user_id = g.user_id AND u.enabled_flag
             JOIN fnd_user_org o ON o.user_id = g.user_id AND o.company_id = ? AND o.site_id = ? AND o.enabled_flag
             WHERE g.responsibility_id = ? AND g.end_date IS NULL AND g.user_id <> ? LIMIT 1',
            [$this->user['company_id'], $this->user['site_id'], self::OWNER, $userId],
        )->getRow()) {
            throw new RuleException('LAST_OWNER', 'Tambak harus punya minimal satu owner aktif.');
        }
    }

    /** Akun dengan peran aktif di tambak sesi; baris user & perannya dikunci. */
    private function account(string $userId): array
    {
        return $this->db->query(
            'SELECT u.user_id, u.user_name, u.email_address, u.enabled_flag, g.responsibility_id FROM fnd_user u
             JOIN fnd_user_org o ON o.user_id = u.user_id AND o.company_id = ? AND o.site_id = ? AND o.enabled_flag
             JOIN fnd_resp_groups g ON g.user_id = u.user_id AND g.end_date IS NULL
             WHERE u.user_id = ? FOR UPDATE OF u, g',
            [$this->user['company_id'], $this->user['site_id'], $userId],
        )->getRowArray() ?? throw new RuleException('USER_NOT_FOUND', 'Akun tidak ditemukan di tambak ini.', 404);
    }

    /** Pekerja lapangan (peran CRAB_WORKER aktif) di tambak sesi; baris user dikunci. */
    private function worker(string $userId): array
    {
        return $this->db->query(
            'SELECT u.user_id, u.user_name, u.enabled_flag FROM fnd_user u
             JOIN fnd_user_org o ON o.user_id = u.user_id AND o.company_id = ? AND o.site_id = ? AND o.enabled_flag
             JOIN fnd_resp_groups g ON g.user_id = u.user_id AND g.end_date IS NULL AND g.responsibility_id = ?
             WHERE u.user_id = ? FOR UPDATE OF u',
            [$this->user['company_id'], $this->user['site_id'], self::WORKER, $userId],
        )->getRowArray() ?? throw new RuleException('WORKER_NOT_FOUND', 'Pekerja tidak ditemukan di tambak ini.', 404);
    }
}
