<?php

namespace App\Controllers\Crab\Ajax;

use App\Services\Crab\FeedService;
use App\Services\Crab\RuleException;

/** POST|DELETE /crab/ajax/pakan/jenis, /crab/ajax/pakan/penerimaan (F-24) dan /crab/ajax/penyesuaian (validateAdjustment di penyesuaian.js). */
class Feed extends Action
{
    private const NOTE = ['label' => 'Catatan', 'rules' => 'permit_empty|max_length[200]'];
    private const ITEM = ['label' => 'Item pakan', 'rules' => 'required|is_natural_no_zero'];

    public function addItem()
    {
        return $this->run(function (): array {
            $in   = $this->input();
            $data = ['name' => trim((string) ($in['name'] ?? '')), 'type' => mb_strtolower(trim((string) ($in['type'] ?? ''))), 'minStock' => trim((string) ($in['minStock'] ?? ''))];
            $this->check(['name' => ['label' => 'Nama pakan', 'rules' => 'required|max_length[150]'], 'type' => ['label' => 'Jenis', 'rules' => 'permit_empty|max_length[30]'],
                'minStock' => ['label' => 'Stok minimum', 'rules' => 'required|decimal|greater_than_equal_to[0]|less_than_equal_to[100000]']], $data);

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
            $in = $this->check(['itemId' => self::ITEM, 'qty' => ['label' => 'Jumlah', 'rules' => 'required|decimal|greater_than[0]|less_than_equal_to[100000]'],
                'price' => ['label' => 'Harga per satuan', 'rules' => 'required|decimal|greater_than[0]|less_than_equal_to[100000000]'], 'note' => self::NOTE]);

            return (new FeedService($this->user()))->receive((int) $in['itemId'], (float) $in['qty'], (float) $in['price'], trim((string) ($in['note'] ?? '')));
        }, static fn (array $d): string => "Penerimaan {$d['docNo']} · {$d['item']} diposting");
    }

    public function adjust()
    {
        return $this->run(function (): array {
            $in = $this->check(['itemId' => self::ITEM, 'physical' => ['label' => 'Stok fisik', 'rules' => 'required|decimal|greater_than_equal_to[0]|less_than_equal_to[100000]'],
                'reason' => ['label' => 'Alasan', 'rules' => 'required|in_list[' . implode(',', FeedService::REASONS) . ']'], 'note' => self::NOTE]);
            $note = trim((string) ($in['note'] ?? ''));
            if ($in['reason'] === 'lainnya' && $note === '') {
                throw new RuleException('VALIDATION', 'Catatan wajib bila alasan Lainnya.', 422, ['note' => 'Catatan wajib bila alasan Lainnya.']);
            }

            return (new FeedService($this->user()))->adjust((int) $in['itemId'], (float) $in['physical'], $in['reason'], $note);
        }, static fn (array $d): string => "Penyesuaian {$d['docNo']} diposting");
    }
}
