<?php

namespace App\Controllers\Pakan;

use App\Controllers\CrabController;
use App\Services\Crab\FeedService;

/**
 * Pakan › Stok & pembelian: jenis pakan dan penerimaan pakan ke gudang tambak (F-24). Stok gudang tambak, bukan per batch.
 *
 *   GET    /pakan                        halaman
 *   GET    /crab/ajax/pakan              data
 *   POST   /crab/ajax/pakan/jenis        tambah jenis pakan
 *   DELETE /crab/ajax/pakan/jenis/<id>   hapus jenis pakan tanpa stok
 *   POST   /crab/ajax/pakan/penerimaan   posting penerimaan (harga rata-rata tertimbang)
 */
class Stok extends CrabController
{
    protected string $page  = 'pakan';
    protected string $title = 'Pakan';

    protected array $dataKeys = ['feedStock', 'purchases'];

    public function addItem()
    {
        return $this->run(function (): array {
            $in   = $this->input();
            $data = ['name' => trim((string) ($in['name'] ?? '')), 'type' => mb_strtolower(trim((string) ($in['type'] ?? ''))), 'minStock' => trim((string) ($in['minStock'] ?? ''))];
            $this->check([
                'name'     => ['label' => 'Nama pakan', 'rules' => 'required|max_length[150]'],
                'type'     => ['label' => 'Jenis', 'rules' => 'permit_empty|max_length[30]'],
                'minStock' => ['label' => 'Stok minimum', 'rules' => 'required|decimal|greater_than_equal_to[0]|less_than_equal_to[100000]'],
            ], $data);

            return (new FeedService($this->user()))->addItem($data['name'], $data['type'], (float) $data['minStock']);
        }, static fn (array $d): string => "Pakan {$d['item']} ditambahkan");
    }

    public function removeItem(string $id)
    {
        return $this->run(fn (): array => (new FeedService($this->user()))->removeItem((int) $id), static fn (array $d): string => "Pakan {$d['item']} dihapus");
    }

    public function receive()
    {
        return $this->run(function (): array {
            $in = $this->check([
                'itemId' => ['label' => 'Item pakan', 'rules' => 'required|is_natural_no_zero'],
                'qty'    => ['label' => 'Jumlah', 'rules' => 'required|decimal|greater_than[0]|less_than_equal_to[100000]'],
                'price'  => ['label' => 'Harga per satuan', 'rules' => 'required|decimal|greater_than[0]|less_than_equal_to[100000000]'],
                'note'   => self::NOTE,
            ]);

            return (new FeedService($this->user()))->receive((int) $in['itemId'], (float) $in['qty'], (float) $in['price'], trim((string) ($in['note'] ?? '')));
        }, static fn (array $d): string => "Penerimaan {$d['docNo']} · {$d['item']} diposting");
    }
}
