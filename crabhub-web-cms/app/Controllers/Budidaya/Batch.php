<?php

namespace App\Controllers\Budidaya;

use App\Controllers\CrabController;
use App\Services\Crab\BatchService;

/**
 * Budidaya › Batch & apartemen: buat batch (validateBatchForm di budidaya.js), mulai batch, pindah ke/dari karantina (F-18).
 *
 *   GET   /budidaya                      halaman
 *   GET   /crab/ajax/budidaya            data
 *   POST  /crab/ajax/budidaya            buat batch DRAFT
 *   PATCH /crab/ajax/budidaya/mulai      aktifkan batch + gudang virtual
 *   PATCH /crab/ajax/budidaya/karantina  pindah kepiting ke/dari rak karantina
 *   PATCH /crab/ajax/budidaya/jadwal     durasi, jam pakan, hari cek air, harga bibit (F-15)
 */
class Batch extends CrabController
{
    protected string $page  = 'budidaya';
    protected string $title = 'Budidaya';

    protected array $dataKeys = ['batches', 'apartments'];

    public function create()
    {
        return $this->run(function (): array {
            $in = $this->input();
            $in = ['name' => trim((string) ($in['name'] ?? '')), 'days' => $in['days'] ?? '', 'seedCost' => $in['seedCost'] ?? ''];
            $this->check([
                'name'     => ['label' => 'Nama batch', 'rules' => 'required|max_length[150]'],
                'days'     => self::DAYS,
                'seedCost' => self::SEED_COST,
            ], $in);

            return (new BatchService($this->user()))->create($in['name'], (int) $in['days'], self::money($in['seedCost']));
        }, static fn (array $d): string => "Batch {$d['batch']} dibuat");
    }

    private const DAYS      = ['label' => 'Masa pembesaran', 'rules' => 'required|is_natural_no_zero|greater_than_equal_to[15]|less_than_equal_to[60]'];
    private const SEED_COST = ['label' => 'Harga bibit per ekor', 'rules' => 'permit_empty|decimal|greater_than_equal_to[0]|less_than_equal_to[1000000]'];

    private static function money(mixed $v): ?float
    {
        return $v === '' || $v === null ? null : (float) $v;
    }

    public function schedule()
    {
        return $this->run(function (): array {
            $in = $this->input();
            $in = ['batch' => $in['batch'] ?? '', 'days' => $in['days'] ?? '', 'feedTime' => $in['feedTime'] ?? '', 'waterWeekday' => $in['waterWeekday'] ?? '', 'seedCost' => $in['seedCost'] ?? ''];
            $this->check([
                'batch'        => ['label' => 'Batch', 'rules' => 'required|max_length[50]'],
                'days'         => self::DAYS,
                'feedTime'     => ['label' => 'Jam pakan', 'rules' => 'permit_empty|regex_match[/^([01]\\d|2[0-3]):[0-5]\\d$/]'],
                'waterWeekday' => ['label' => 'Hari cek air', 'rules' => 'permit_empty|is_natural_no_zero|less_than_equal_to[7]'],
                'seedCost'     => self::SEED_COST,
            ], $in);

            return (new BatchService($this->user()))->schedule($in['batch'], (int) $in['days'], $in['feedTime'] === '' ? null : $in['feedTime'],
                $in['waterWeekday'] === '' ? null : (int) $in['waterWeekday'], self::money($in['seedCost']));
        }, static fn (array $d): string => "Jadwal batch {$d['batch']} disimpan");
    }

    public function start()
    {
        return $this->run(function (): array {
            $in = $this->check(['batch' => ['label' => 'Batch', 'rules' => 'required|max_length[50]']]);

            return (new BatchService($this->user()))->start($in['batch']);
        }, static fn (array $d): string => "Batch {$d['batch']} dimulai dengan {$d['boxes']} box");
    }

    public function quarantine()
    {
        return $this->run(function (): array {
            $in = $this->check(['apt' => ['label' => 'Kode apartemen', 'rules' => 'required|max_length[30]']]);

            return (new BatchService($this->user()))->moveQuarantine($in['apt']);
        }, static fn (array $d): string => "Kepiting dipindah dari {$d['from']} ke {$d['to']}");
    }
}
