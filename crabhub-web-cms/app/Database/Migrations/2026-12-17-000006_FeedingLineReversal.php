<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Bentrok pakan (FEEDING_DUPLICATE) diterima/digabung lewat pembalikan, bukan UPDATE line yang sudah diposting:
 * line lama REVERSED (+ transaksi REVERSAL), line baru POSTED. Satu line POSTED per rak per hari.
 */
class FeedingLineReversal extends Migration
{
    public function up(): void
    {
        $this->db->query("ALTER TABLE crab_feeding_lines
            ADD COLUMN line_status varchar(20) NOT NULL DEFAULT 'POSTED' CHECK (line_status IN ('POSTED', 'REVERSED')),
            ADD COLUMN reversed_by_line_id bigint REFERENCES crab_feeding_lines,
            ADD COLUMN reversal_transaction_id bigint REFERENCES mtl_inventory_transactions,
            DROP CONSTRAINT crab_feeding_lines_feeding_header_id_rack_id_key");
        $this->db->query("CREATE UNIQUE INDEX ux_crab_feeding_line_posted ON crab_feeding_lines (feeding_header_id, rack_id) WHERE line_status = 'POSTED'");
    }

    public function down(): void
    {
        $this->db->query('DROP INDEX IF EXISTS ux_crab_feeding_line_posted');
        $this->db->query("DELETE FROM crab_feeding_lines WHERE line_status = 'REVERSED'");
        $this->db->query('ALTER TABLE crab_feeding_lines DROP COLUMN reversal_transaction_id, DROP COLUMN reversed_by_line_id, DROP COLUMN line_status,
            ADD CONSTRAINT crab_feeding_lines_feeding_header_id_rack_id_key UNIQUE (feeding_header_id, rack_id)');
    }
}
