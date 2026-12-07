<?php

namespace App\Controllers\Crab\Ajax;

use App\Services\Crab\AccountService;
use App\Services\Crab\RuleException;

/** /crab/ajax/peran/… (hak profil.akun): tambah pekerja, aktif/nonaktif & rak pekerja, ganti peran akun. */
class Account extends Action
{
    public function addWorker()
    {
        return $this->run(function (): array {
            $in   = $this->input();
            $data = ['name' => trim((string) ($in['name'] ?? '')), 'rack' => trim((string) ($in['rack'] ?? ''))];
            $this->check(['name' => ['label' => 'Nama', 'rules' => 'required|max_length[150]'], 'rack' => ['label' => 'Rak', 'rules' => 'required|max_length[20]']], $data);

            return (new AccountService($this->user()))->addWorker($data['name'], $data['rack']);
        }, static fn (array $d): string => "{$d['name']} ditambahkan");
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

    public function changeRole(string $userId)
    {
        return $this->run(function () use ($userId): array {
            $in = $this->check(['responsibility' => ['label' => 'Peran', 'rules' => 'required|max_length[30]']]);

            return (new AccountService($this->user()))->changeRole($userId, $in['responsibility']);
        }, static fn (array $d): string => "Peran {$d['name']} disimpan");
    }
}
