<?php

declare(strict_types=1);

namespace App\Services\Crab;

/**
 * Pakan dari HP: ambil pakan gudang tambak → gudang virtual batch (F-16) dan pemberian pakan per rak per hari (F-17).
 * Stok tidak boleh minus: kurang → STOCK_INSUFFICIENT (409, disimpan sebagai konflik oleh SyncService).
 */
final class FeedingService extends TenantService
{
    /**
     * @param array $batch baris crab_batch_headers_all (sudah dikunci)
     * @param list<array{item_id: int, qty: float}> $lines
     *
     * @return int transfer_header_id
     */
    public function takeFeed(array $batch, array $lines, string $capturedAt, array $offline): int
    {
        return $this->tx(function () use ($batch, $lines, $capturedAt, $offline): int {
            $farm = $this->warehouse();
            $num  = (new DocSequenceService($this->db))->next($this->user['company_id'], 'TRF', date: $capturedAt);
            $this->db->table('crab_stock_transfer_headers')->insert($this->row([
                'transfer_num' => $num, 'batch_header_id' => $batch['batch_header_id'], 'source_warehouse_id' => $farm,
                'virtual_warehouse_id' => $batch['virtual_warehouse_id'], 'transfer_date' => substr($capturedAt, 0, 10), 'captured_at' => $capturedAt,
            ] + $offline));
            $header = (int) $this->db->insertID();
            $stock  = new StockService($this->db);
            $total  = [0.0, 0.0];
            foreach ($lines as $i => ['item_id' => $itemId, 'qty' => $qty]) {
                $item = $this->feedItem($itemId);
                $bal  = $this->db->query(
                    'SELECT onhand_qty, item_cost FROM mtl_onhand_quantities WHERE company_id = ? AND warehouse_id = ? AND item_id = ? FOR UPDATE',
                    [$this->user['company_id'], $farm, $itemId],
                )->getRow();
                $stock->transfer($this->row([
                    'item_id' => $itemId, 'transaction_type' => 'CRAB_STOCK_TRANSFER', 'uom_code' => $item['primary_uom_code'], 'transaction_date' => $capturedAt,
                    'doc_num' => $num, 'source_doc_type' => 'BATCH', 'source_doc_id' => $batch['batch_header_id'],
                    'posted_by' => $this->user['user_id'], 'posted_date' => $capturedAt,
                ]), $farm, $batch['virtual_warehouse_id'], $qty);
                $cost = (float) ($bal->item_cost ?? 0);
                $this->db->table('crab_stock_transfer_lines')->insert(['created_by' => $this->user['user_id'], 'last_updated_by' => $this->user['user_id']] + [
                    'transfer_header_id' => $header, 'line_num' => $i + 1, 'item_id' => $itemId, 'uom_code' => $item['primary_uom_code'], 'transfer_qty' => $qty,
                    'source_available_qty' => (float) ($bal->onhand_qty ?? 0), 'unit_cost' => $cost, 'total_cost' => round($qty * $cost, 6),
                ]);
                $total = [$total[0] + $qty, $total[1] + $qty * $cost];
            }
            $this->db->table('crab_stock_transfer_headers')->where('transfer_header_id', $header)->update(['total_qty' => $total[0], 'total_cost' => round($total[1], 6)]);
            $this->audit('crab_stock_transfer_headers', $header, 'POST', null, ['transfer_num' => $num, 'lines' => $lines]);

            return $header;
        });
    }

    /** @return int feeding_line_id */
    public function feed(array $batch, string $rackCode, int $itemId, float $qtyKg, string $capturedAt, array $offline): int
    {
        return $this->tx(function () use ($batch, $rackCode, $itemId, $qtyKg, $capturedAt, $offline): int {
            $rack = $this->rack(strtoupper($rackCode));
            $item = $this->feedItem($itemId);
            $date = substr($capturedAt, 0, 10);
            $this->db->query(
                'INSERT INTO crab_feeding_headers (company_id, site_id, feeding_num, batch_header_id, feeding_date, created_by, last_updated_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?) ON CONFLICT (batch_header_id, feeding_date) DO NOTHING',
                [$this->user['company_id'], $this->user['site_id'], (new DocSequenceService($this->db))->next($this->user['company_id'], 'FED', date: $date),
                    $batch['batch_header_id'], $date, $this->user['user_id'], $this->user['user_id']],
            );
            $header = $this->db->query('SELECT feeding_header_id FROM crab_feeding_headers WHERE batch_header_id = ? AND feeding_date = ? FOR UPDATE', [$batch['batch_header_id'], $date])->getRow()->feeding_header_id;
            if ($this->db->query('SELECT 1 FROM crab_feeding_lines WHERE feeding_header_id = ? AND rack_id = ?', [$header, $rack['rack_id']])->getRow()) {
                throw new RuleException('FEEDING_DUPLICATE', "Rak {$rack['rack_code']} sudah diberi pakan pada {$date}.");
            }
            $vwh  = $batch['virtual_warehouse_id'];
            $cost = (float) ($this->db->query('SELECT item_cost FROM mtl_onhand_quantities WHERE company_id = ? AND warehouse_id = ? AND item_id = ?', [$this->user['company_id'], $vwh, $itemId])->getRow()->item_cost ?? 0);
            $trx  = (new StockService($this->db))->post($this->row([
                'warehouse_id' => $vwh, 'item_id' => $itemId, 'transaction_type' => 'CRAB_FEED_USAGE', 'transaction_qty' => -$qtyKg, 'uom_code' => $item['primary_uom_code'],
                'transaction_date' => $capturedAt, 'source_doc_type' => 'BATCH', 'source_doc_id' => $batch['batch_header_id'],
                'posted_by' => $this->user['user_id'], 'posted_date' => $capturedAt,
            ]));
            $row = [
                'feeding_header_id' => $header, 'rack_id' => $rack['rack_id'], 'item_id' => $itemId, 'feed_qty' => $qtyKg, 'unit_cost' => $cost,
                'total_cost' => round($qtyKg * $cost, 6), 'inventory_transaction_id' => $trx, 'captured_at' => $capturedAt,
                'occupied_count' => (int) $this->db->query(
                    "SELECT count(*) AS n FROM crab_cycles c JOIN crab_apartments a USING (apartment_id) WHERE a.rack_id = ? AND c.batch_header_id = ? AND c.cycle_status IN ('GROWING', 'READY_HARVEST')",
                    [$rack['rack_id'], $batch['batch_header_id']],
                )->getRow()->n,
            ] + $offline;
            $this->db->table('crab_feeding_lines')->insert($this->row($row));
            $id = (int) $this->db->insertID();
            $this->audit('crab_feeding_lines', $id, 'POST', null, $row);

            return $id;
        });
    }

    private function feedItem(int $itemId): array
    {
        return $this->db->query(
            "SELECT item_id, primary_uom_code FROM mtl_items_all WHERE company_id = ? AND item_id = ? AND item_category = 'FEED' AND enabled_flag",
            [$this->user['company_id'], $itemId],
        )->getRowArray() ?? throw new RuleException('ITEM_NOT_FOUND', 'Item pakan tidak ditemukan.', 404);
    }
}
