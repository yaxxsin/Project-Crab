<?php

namespace App\Services\Crab;

/**
 * Stok pakan di gudang fisik tambak: penerimaan dari pemasok (F-24, harga rata-rata tertimbang) dan penyesuaian hasil
 * hitung fisik. Dokumen POSTED tidak diubah; koreksi = dokumen baru (ledger append-only).
 */
final class FeedService extends TenantService
{
    public const REASONS = ['hitung', 'rusak', 'tumpah', 'kedaluwarsa', 'lainnya'];

    public function receive(int $itemId, float $qty, float $price, string $note): array
    {
        return $this->tx(function () use ($itemId, $qty, $price, $note): array {
            $item = $this->feed($itemId);
            $doc  = $this->post($item, 'RECEIPT', 'RCV', $qty, ['unit_cost' => $price, 'remarks' => $note === '' ? null : $note]);

            return ['docNo' => $doc, 'item' => $item['item_name']];
        });
    }

    /** Stok fisik hasil hitung → selisih terhadap stok sistem saat ini (dihitung server, bukan dari layar). */
    public function adjust(int $itemId, float $physical, string $reason, string $note): array
    {
        return $this->tx(function () use ($itemId, $physical, $reason, $note): array {
            $item = $this->feed($itemId);
            $diff = round($physical - (float) ($this->db->query(
                'SELECT onhand_qty FROM mtl_onhand_quantities WHERE company_id = ? AND warehouse_id = ? AND item_id = ? FOR UPDATE',
                [$this->user['company_id'], $this->warehouse(), $itemId],
            )->getRow()->onhand_qty ?? 0), 6);
            if ($diff == 0) {
                throw new RuleException('NO_DIFFERENCE', 'Sama dengan stok sistem; tidak ada selisih.', 422);
            }
            $doc = $this->post($item, 'ADJUSTMENT', 'ADJ', $diff, ['reason_code' => $reason, 'remarks' => $note === '' ? null : $note]);

            return ['docNo' => $doc, 'item' => $item['item_name'], 'qty' => $diff];
        });
    }

    private function post(array $item, string $type, string $code, float $qty, array $extra): string
    {
        $now = date('Y-m-d H:i:s');
        $doc = (new DocSequenceService($this->db))->next($this->user['company_id'], $code, date: $now);
        $row = $this->row([
            'warehouse_id' => $this->warehouse(), 'item_id' => $item['item_id'], 'transaction_type' => $type, 'transaction_qty' => $qty,
            'uom_code' => $item['primary_uom_code'], 'transaction_date' => $now, 'doc_num' => $doc,
            'posted_by' => $this->user['user_id'], 'posted_date' => $now,
        ] + $extra);
        $id = (new StockService($this->db))->post($row);
        $this->audit('mtl_inventory_transactions', $id, 'POST', null, $row);

        return $doc;
    }

    private function feed(int $itemId): array
    {
        return $this->db->query(
            "SELECT item_id, item_name, primary_uom_code FROM mtl_items_all WHERE company_id = ? AND item_id = ? AND item_category = 'FEED' AND enabled_flag",
            [$this->user['company_id'], $itemId],
        )->getRowArray() ?? throw new RuleException('ITEM_NOT_FOUND', 'Item pakan tidak ditemukan.', 404);
    }
}
