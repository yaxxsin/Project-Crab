<?php

namespace App\Controllers\Budidaya;

use App\Controllers\CrabController;
use App\Services\Crab\RackService;

/**
 * Budidaya › Rak & box: tambah/ubah/hapus rak, generate & hapus box (validateRack, validateGenerateBoxes di rak.js).
 *
 *   GET    /budidaya/rak                  halaman
 *   GET    /crab/ajax/rak                 data
 *   POST   /crab/ajax/rak                 tambah rak
 *   PATCH  /crab/ajax/rak/<kode>          ubah catatan rak
 *   DELETE /crab/ajax/rak/<kode>          hapus rak kosong
 *   POST   /crab/ajax/rak/<kode>/box      generate box
 *   DELETE /crab/ajax/rak/box/<kode>      hapus box kosong
 */
class Rak extends CrabController
{
    protected string $page  = 'rak';
    protected string $menu  = 'budidaya';
    protected string $title = 'Rak & Box';

    protected array $dataKeys = ['batches', 'apartments', 'workers', 'racks', 'lastBoxNo'];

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
