<?php

namespace App\Services\Crab;

use CodeIgniter\Database\BaseConnection;

/**
 * Nomor dokumen <KODE>/{YY}{SEQ:6}, mis. CRB/26000123 (ERD §1, LLD §5.1).
 * Satu UPSERT ... RETURNING: baris urutan terkunci sampai transaksi pemanggil selesai, jadi aman untuk request paralel.
 */
final class DocSequenceService
{
    public function __construct(private ?BaseConnection $db = null)
    {
        $this->db ??= db_connect();
    }

    /** @param string $date tanggal dokumen (menentukan tahun urutan), default hari ini */
    public function next(string $companyId, string $code, string $siteId = '', string $warehouseId = '', ?string $date = null): string
    {
        $year = (int) date('Y', strtotime($date ?? 'today'));
        $row  = $this->db->query(
            'INSERT INTO fnd_doc_sequences (company_id, site_id, warehouse_id, doc_seq_code, doc_seq_year, last_number)
             VALUES (?, ?, ?, ?, ?, 1)
             ON CONFLICT (company_id, site_id, warehouse_id, doc_seq_code, doc_seq_year)
             DO UPDATE SET last_number = fnd_doc_sequences.last_number + 1, last_update_date = CURRENT_TIMESTAMP
             RETURNING last_number',
            [$companyId, $siteId, $warehouseId, $code, $year],
        )->getRow();

        return sprintf('%s/%02d%06d', $code, $year % 100, $row->last_number);
    }
}
