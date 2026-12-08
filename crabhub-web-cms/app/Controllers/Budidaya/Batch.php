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
            $in = ['name' => trim((string) ($in['name'] ?? '')), 'days' => $in['days'] ?? ''];
            $this->check([
                'name' => ['label' => 'Nama batch', 'rules' => 'required|max_length[150]'],
                'days' => ['label' => 'Masa pembesaran', 'rules' => 'required|is_natural_no_zero|greater_than_equal_to[15]|less_than_equal_to[60]'],
            ], $in);

            return (new BatchService($this->user()))->create($in['name'], (int) $in['days']);
        }, static fn (array $d): string => "Batch {$d['batch']} dibuat");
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
