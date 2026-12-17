<?php

namespace App\Services\Crab;

/**
 * Stok pakan di gudang fisik tambak: penerimaan dari pemasok (F-24, harga rata-rata tertimbang) dan penyesuaian hasil
 * hitung fisik. Dokumen POSTED tidak diubah; koreksi = dokumen baru (ledger append-only).
 */
final class FeedService extends TenantService
{
    public const REASONS = ['hitung', 'rusak', 'tumpah', 'kedaluwarsa', 'lainnya'];

    /** Jenis pakan baru (satuan kg, stok 0); nama unik per perusahaan, kode PKN-0001… dibuat server. */
    public function addItem(string $name, string $type, float $minStock): array
    {
        return $this->tx(function () use ($name, $type, $minStock): array {
            $company = $this->user['company_id'];
            $this->db->query('SELECT pg_advisory_xact_lock(hashtext(?))', ['mtl_items_all:' . $company]); // nomor kode tidak balapan
            if ($this->db->query("SELECT 1 FROM mtl_items_all WHERE company_id = ? AND item_category = 'FEED' AND enabled_flag AND lower(item_name) = lower(?)", [$company, $name])->getRow()) {
                throw new RuleException('ITEM_EXISTS', "Pakan {$name} sudah ada.");
            }
            $no  = (int) $this->db->query("SELECT coalesce(max(substring(item_code FROM 5)::int), 0) AS n FROM mtl_items_all WHERE company_id = ? AND item_code ~ '^PKN-[0-9]+$'", [$company])->getRow()->n;
            $row = ['company_id' => $company, 'item_code' => sprintf('PKN-%04d', $no + 1), 'item_name' => $name, 'item_category' => 'FEED',
                'item_type' => $type === '' ? null : $type, 'primary_uom_code' => 'KG', 'min_stock_qty' => $minStock,
                'created_by' => $this->user['user_id'], 'last_updated_by' => $this->user['user_id']];
            $this->db->table('mtl_items_all')->insert($row);
            $this->audit('mtl_items_all', $this->db->insertID(), 'INSERT', null, $row);

            return ['item' => $name, 'code' => $row['item_code']];
        });
    }

    /** Hapus = enabled_flag false (riwayat transaksi tetap); ditolak bila masih ada stok di gudang mana pun, termasuk gudang batch. */
    public function removeItem(int $itemId): array
    {
        return $this->tx(function () use ($itemId): array {
            $item  = $this->feed($itemId);
            $stock = (float) $this->db->query('SELECT coalesce(sum(onhand_qty), 0) AS n FROM mtl_onhand_quantities WHERE company_id = ? AND item_id = ?', [$this->user['company_id'], $itemId])->getRow()->n;
            if ($stock > 0) {
                throw new RuleException('ITEM_HAS_STOCK', "Stok {$item['item_name']} masih " . str_replace('.', ',', (string) round($stock, 3)) . ' ' . strtolower($item['primary_uom_code']) . '. Sesuaikan ke 0 dulu sebelum dihapus.');
            }
            $this->db->table('mtl_items_all')->where('item_id', $itemId)->update($this->touch(['enabled_flag' => false]));
            $this->audit('mtl_items_all', $itemId, 'DELETE', ['item_name' => $item['item_name']]);

            return ['item' => $item['item_name']];
        });
    }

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
            "SELECT item_id, item_name, primary_uom_code FROM mtl_items_all WHERE company_id = ? AND item_id = ? AND item_category = 'FEED' AND enabled_flag FOR UPDATE", // hapus vs penerimaan tidak balapan
            [$this->user['company_id'], $itemId],
        )->getRowArray() ?? throw new RuleException('ITEM_NOT_FOUND', 'Item pakan tidak ditemukan.', 404);
    }
}
