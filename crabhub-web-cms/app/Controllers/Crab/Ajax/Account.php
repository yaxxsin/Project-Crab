<?php

namespace App\Controllers\Crab\Ajax;

use App\Services\Crab\AccountService;
use App\Services\Crab\RuleException;

/** /crab/ajax/peran/… (hak profil.akun): tambah pengguna, aktif/nonaktif akun, rak pekerja, ganti peran akun. */
class Account extends Action
{
    public function addAccount()
    {
        return $this->run(function (): array {
            $in   = $this->input();
            $data = ['name' => trim((string) ($in['name'] ?? '')), 'email' => strtolower(trim((string) ($in['email'] ?? ''))),
                'role' => (string) ($in['role'] ?? ''), 'rack' => trim((string) ($in['rack'] ?? '')), 'password' => (string) ($in['password'] ?? '')];
            // Kata sandi minimal 10 karakter (PRD LLD §10).
            $this->check(['name' => ['label' => 'Nama', 'rules' => 'required|max_length[150]'], 'email' => ['label' => 'Email', 'rules' => 'required|valid_email|max_length[150]'],
                'role' => ['label' => 'Peran', 'rules' => 'required|max_length[30]'], 'rack' => ['label' => 'Rak', 'rules' => 'permit_empty|max_length[20]'],
                'password' => ['label' => 'Kata sandi', 'rules' => 'required|min_length[10]|max_length[128]']], $data);

            return (new AccountService($this->user()))->addAccount($data['name'], $data['email'], $data['role'], $data['password'], $data['rack']);
        }, static fn (array $d): string => "Akun {$d['name']} ditambahkan");
    }

    /** Body {active: bool} atau {racks: [kode rak]}. */
    public function updateWorker(string $userId)
    {
        return $this->run(function () use ($userId): array {
            $in  = $this->input();
            $svc = new AccountService($this->user());
            if (is_bool($in['active'] ?? null)) {
                return $svc->setActive($userId, $in['active']);
            }
            if (isset($in['racks']) && is_array($in['racks']) && array_filter($in['racks'], 'is_string') === $in['racks'] && count($in['racks']) <= 50) {
                return $svc->setRacks($userId, $in['racks']);
            }

            throw new RuleException('VALIDATION', 'Kirim status aktif atau daftar rak.', 422);
        }, static fn (array $d): string => isset($d['active'])
            ? $d['name'] . ($d['active'] ? ' diaktifkan' : ' dinonaktifkan')
            : 'Rak ' . (implode(', ', $d['racks']) ?: '—') . " untuk {$d['name']}");
    }

    /** Body {active: bool} atau {responsibility: id}. */
    public function updateAccount(string $userId)
    {
        return $this->run(function () use ($userId): array {
            $in  = $this->input();
            $svc = new AccountService($this->user());
            if (is_bool($in['active'] ?? null)) {
                return $svc->setActive($userId, $in['active']);
            }
            $in = $this->check(['responsibility' => ['label' => 'Peran', 'rules' => 'required|max_length[30]']], $in);

            return $svc->changeRole($userId, $in['responsibility']);
        }, static fn (array $d): string => isset($d['active']) ? $d['name'] . ($d['active'] ? ' diaktifkan' : ' dinonaktifkan') : "Peran {$d['name']} disimpan");
    }
}
