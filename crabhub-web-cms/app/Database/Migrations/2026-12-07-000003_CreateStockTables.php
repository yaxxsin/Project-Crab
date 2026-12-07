<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Item & stok (ERD §4, `mtl_*`): satuan, item bibit/pakan, saldo per gudang, dan ledger transaksi stok.
 * Ledger bersifat append-only: koreksi lewat ADJUSTMENT/REVERSAL baru (PRD §8), bukan UPDATE/DELETE.
 */
class CreateStockTables extends Migration
{
    public function up(): void
    {
        $audit = CreateFoundationTables::AUDIT;
        $sql   = [
            "CREATE TABLE mtl_uom_classes (
                uom_class varchar(30) PRIMARY KEY,
                description varchar(150),
                {$audit})",

            "CREATE TABLE mtl_units_of_measure (
                uom_code varchar(10) PRIMARY KEY,
                uom_class varchar(30) NOT NULL REFERENCES mtl_uom_classes,
                unit_of_measure varchar(50) NOT NULL,
                base_uom_flag boolean NOT NULL DEFAULT false,
                conversion_rate numeric(18,6) NOT NULL DEFAULT 1 CHECK (conversion_rate > 0),
                {$audit})",

            // item_type: jenis pakan di UI (pelet, rucah, ...). min_stock_qty: batas peringatan stok menipis.
            "CREATE TABLE mtl_items_all (
                item_id bigserial PRIMARY KEY,
                company_id varchar(10) NOT NULL REFERENCES hr_organizations,
                item_code varchar(50) NOT NULL,
                item_name varchar(150) NOT NULL,
                item_category varchar(30) NOT NULL CHECK (item_category IN ('SEED', 'FEED', 'FINISHED')),
                item_type varchar(30),
                primary_uom_code varchar(10) NOT NULL REFERENCES mtl_units_of_measure,
                min_stock_qty numeric(18,6) NOT NULL DEFAULT 0 CHECK (min_stock_qty >= 0),
                enabled_flag boolean NOT NULL DEFAULT true,
                {$audit},
                UNIQUE (company_id, item_code))",

            // Saldo & harga rata-rata tertimbang per gudang. Stok tidak boleh minus (PRD §8).
            "CREATE TABLE mtl_onhand_quantities (
                company_id varchar(10) NOT NULL,
                warehouse_id varchar(30) NOT NULL,
                item_id bigint NOT NULL REFERENCES mtl_items_all,
                onhand_qty numeric(18,6) NOT NULL DEFAULT 0 CHECK (onhand_qty >= 0),
                item_cost numeric(18,6) NOT NULL DEFAULT 0 CHECK (item_cost >= 0),
                {$audit},
                PRIMARY KEY (company_id, warehouse_id, item_id),
                FOREIGN KEY (company_id, warehouse_id) REFERENCES hr_organization_io)",

            // transaction_qty bertanda (+ masuk, - keluar). reason_code: alasan adjustment di UI (K-9).
            "CREATE TABLE mtl_inventory_transactions (
                transaction_id bigserial PRIMARY KEY,
                company_id varchar(10) NOT NULL,
                site_id varchar(30) NOT NULL,
                warehouse_id varchar(30) NOT NULL,
                item_id bigint NOT NULL REFERENCES mtl_items_all,
                transaction_type varchar(30) NOT NULL CHECK (transaction_type IN ('RECEIPT', 'CRAB_STOCK_TRANSFER', 'CRAB_FEED_USAGE', 'ADJUSTMENT', 'REVERSAL')),
                transaction_date timestamp NOT NULL,
                transaction_qty numeric(18,6) NOT NULL CHECK (transaction_qty <> 0),
                uom_code varchar(10) NOT NULL REFERENCES mtl_units_of_measure,
                unit_cost numeric(18,6) NOT NULL DEFAULT 0 CHECK (unit_cost >= 0),
                total_cost numeric(18,2) NOT NULL DEFAULT 0,
                doc_num varchar(50),
                source_doc_type varchar(30),
                source_doc_id bigint,
                reason_code varchar(30) CHECK (reason_code IN ('rusak', 'hitung', 'kedaluwarsa', 'tumpah', 'lainnya')),
                transfer_warehouse_id varchar(30),
                reversal_of_id bigint REFERENCES mtl_inventory_transactions,
                remarks varchar(500),
                document_status varchar(30) NOT NULL DEFAULT 'POSTED' CHECK (document_status = 'POSTED'),
                posted_by varchar(30),
                posted_date timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
                {$audit},
                FOREIGN KEY (company_id, warehouse_id) REFERENCES hr_organization_io,
                CHECK (transaction_type <> 'ADJUSTMENT' OR reason_code IS NOT NULL))",
            'CREATE INDEX idx_mtl_trx_doc ON mtl_inventory_transactions (source_doc_type, source_doc_id, transaction_date)',
            'CREATE INDEX idx_mtl_trx_item ON mtl_inventory_transactions (company_id, warehouse_id, item_id, transaction_date)',
            'CREATE TRIGGER trg_mtl_inventory_transactions_append_only BEFORE UPDATE OR DELETE ON mtl_inventory_transactions
                FOR EACH ROW EXECUTE FUNCTION xxt_reject_change()',

            "CREATE TABLE mtl_item_costs_history (
                id bigserial PRIMARY KEY,
                company_id varchar(10) NOT NULL,
                warehouse_id varchar(30) NOT NULL,
                item_id bigint NOT NULL REFERENCES mtl_items_all,
                transaction_id bigint REFERENCES mtl_inventory_transactions,
                old_cost numeric(18,6) NOT NULL,
                new_cost numeric(18,6) NOT NULL,
                onhand_qty_after numeric(18,6) NOT NULL,
                {$audit})",
        ];

        foreach ($sql as $q) {
            $this->db->query($q);
        }
    }

    public function down(): void
    {
        $this->db->query('DROP TABLE IF EXISTS mtl_item_costs_history, mtl_inventory_transactions, mtl_onhand_quantities,
            mtl_items_all, mtl_units_of_measure, mtl_uom_classes CASCADE');
    }
}
