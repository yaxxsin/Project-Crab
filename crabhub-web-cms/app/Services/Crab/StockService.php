<?php

namespace App\Services\Crab;

use CodeIgniter\Database\BaseConnection;
use RuntimeException;

/**
 * Posting ledger stok (PRD §8): satu baris mtl_inventory_transactions + saldo & harga rata-rata tertimbang di
 * mtl_onhand_quantities. Saldo tidak boleh minus (juga dijaga CHECK di DB). Dipakai penerimaan, adjustment,
 * pengambilan ke gudang virtual, dan pemakaian pakan.
 */
final class StockService
{
    public function __construct(private ?BaseConnection $db = null)
    {
        $this->db ??= db_connect();
    }

    /**
     * Masuk (qty > 0) dengan unit_cost: harga rata-rata dihitung ulang. Masuk tanpa unit_cost dan semua keluar memakai
     * harga rata-rata gudang saat ini.
     *
     * @param array{company_id: string, site_id: string, warehouse_id: string, item_id: int, transaction_type: string,
     *     transaction_qty: float|int|string, uom_code: string, transaction_date: string, unit_cost?: float|int|string|null}&array<string, mixed> $t
     *
     * @return int transaction_id
     *
     * @throws RuleException STOCK_INSUFFICIENT bila saldo akan minus
     */
    public function post(array $t): int
    {
        $this->db->transException(true)->transStart();

        $key = ['company_id' => $t['company_id'], 'warehouse_id' => $t['warehouse_id'], 'item_id' => $t['item_id']];
        $bal = $this->db->query(
            'SELECT onhand_qty, item_cost FROM mtl_onhand_quantities WHERE company_id = ? AND warehouse_id = ? AND item_id = ? FOR UPDATE',
            array_values($key),
        )->getRow();
        $oldQty  = (float) ($bal->onhand_qty ?? 0);
        $oldCost = (float) ($bal->item_cost ?? 0);
        $qty     = (float) $t['transaction_qty'];
        $newQty  = round($oldQty + $qty, 6);

        if ($newQty < 0) {
            $this->db->transRollback();

            throw new RuleException('STOCK_INSUFFICIENT', 'Stok tidak cukup: tersedia ' . round($oldQty, 3) . ' ' . strtolower($t['uom_code']) . '.');
        }

        $unitCost = $oldCost;
        $newCost  = $oldCost;
        if ($qty > 0 && isset($t['unit_cost'])) {
            $unitCost = (float) $t['unit_cost'];
            $newCost  = round(($oldQty * $oldCost + $qty * $unitCost) / $newQty, 6);
        }

        $this->db->table('mtl_inventory_transactions')->insert([
            ...array_diff_key($t, ['unit_cost' => 0]),
            'unit_cost'  => $unitCost,
            'total_cost' => round($qty * $unitCost, 2),
        ]);
        $trxId = (int) $this->db->insertID();

        $by = $t['posted_by'] ?? null;
        $this->db->query(
            'INSERT INTO mtl_onhand_quantities (company_id, warehouse_id, item_id, onhand_qty, item_cost, created_by, last_updated_by)
             VALUES (?, ?, ?, ?, ?, ?, ?)
             ON CONFLICT (company_id, warehouse_id, item_id)
             DO UPDATE SET onhand_qty = EXCLUDED.onhand_qty, item_cost = EXCLUDED.item_cost,
                 last_update_date = CURRENT_TIMESTAMP, last_updated_by = EXCLUDED.last_updated_by',
            [...array_values($key), $newQty, $newCost, $by, $by],
        );

        if ($newCost !== $oldCost) {
            $this->db->table('mtl_item_costs_history')->insert($key + [
                'transaction_id' => $trxId, 'old_cost' => $oldCost, 'new_cost' => $newCost, 'onhand_qty_after' => $newQty, 'created_by' => $by,
            ]);
        }

        $this->commit();

        return $trxId;
    }

    /** transComplete() yang gagal (transStrict) membatalkan diam-diam: jadikan error. */
    private function commit(): void
    {
        if (! $this->db->transComplete()) {
            throw new RuntimeException('DB_TRANSACTION_FAILED');
        }
    }

    /** Pindah stok antar gudang (mis. gudang tambak → gudang virtual batch) dengan harga rata-rata gudang asal. */
    public function transfer(array $base, string $fromWarehouse, string $toWarehouse, float $qty): void
    {
        $this->db->transException(true)->transStart();
        $cost = $this->db->query(
            'SELECT item_cost FROM mtl_onhand_quantities WHERE company_id = ? AND warehouse_id = ? AND item_id = ?',
            [$base['company_id'], $fromWarehouse, $base['item_id']],
        )->getRow()->item_cost ?? 0;

        $this->post(['warehouse_id' => $fromWarehouse, 'transaction_qty' => -$qty, 'transfer_warehouse_id' => $toWarehouse] + $base);
        $this->post(['warehouse_id' => $toWarehouse, 'transaction_qty' => $qty, 'unit_cost' => $cost, 'transfer_warehouse_id' => $fromWarehouse] + $base);
        $this->commit();
    }
}
