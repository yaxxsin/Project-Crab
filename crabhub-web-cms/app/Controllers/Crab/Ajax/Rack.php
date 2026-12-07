<?php

namespace App\Controllers\Crab\Ajax;

use App\Services\Crab\RackService;

/** /crab/ajax/rak…: tambah/ubah/hapus rak, generate & hapus box (validateRack, validateGenerateBoxes di rak.js). */
class Rack extends Action
{
    private const NOTE = ['label' => 'Catatan', 'rules' => 'permit_empty|max_length[200]'];

    public function create()
    {
        return $this->run(function (): array {
            $in   = $this->input();
            $data = ['code' => strtoupper(trim((string) ($in['code'] ?? ''))), 'note' => trim((string) ($in['note'] ?? ''))];
            $this->check(['code' => ['label' => 'Kode rak', 'rules' => 'required|regex_match[/^[A-Z0-9-]{1,10}$/]'], 'note' => self::NOTE], $data);

            return (new RackService($this->user()))->add($data['code'], ($in['isQuarantine'] ?? false) === true, $data['note']);
        }, static fn (array $d): string => "Rak {$d['rack']} ditambahkan");
    }

    public function note(string $code)
    {
        return $this->run(function () use ($code): array {
            $note = trim((string) ($this->input()['note'] ?? ''));
            $this->check(['note' => self::NOTE], ['note' => $note]);

            return (new RackService($this->user()))->note(urldecode($code), $note);
        }, static fn (array $d): string => "Catatan Rak {$d['rack']} disimpan");
    }

    public function remove(string $code)
    {
        return $this->run(fn (): array => (new RackService($this->user()))->remove(urldecode($code)), static fn (array $d): string => "Rak {$d['rack']} dihapus");
    }

    public function generate(string $code)
    {
        return $this->run(function () use ($code): array {
            $in = $this->check(['count' => ['label' => 'Jumlah box', 'rules' => 'required|is_natural_no_zero|less_than_equal_to[' . RackService::MAX_GENERATE . ']']]);

            return (new RackService($this->user()))->generate(urldecode($code), (int) $in['count']);
        }, static fn (array $d): string => "{$d['count']} box dibuat di Rak {$d['rack']} · {$d['from']}" . ($d['count'] > 1 ? " – {$d['to']}" : ''));
    }

    public function removeBox(string $code)
    {
        return $this->run(fn (): array => (new RackService($this->user()))->removeBox(urldecode($code)), static fn (array $d): string => "{$d['apt']} dihapus");
    }
}
