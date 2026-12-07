<?php

namespace App\Services\Crab;

use App\Services\AuditTrail;
use CodeIgniter\Database\BaseConnection;
use Throwable;

/**
 * Dasar service tulis web (Fase 8): semua baris dibatasi tambak sesi (K-12), satu aksi = satu transaksi,
 * dan setiap perubahan dicatat ke xxt_audit_trail.
 */
abstract class TenantService
{
    protected BaseConnection $db;

    /** @param array{user_id: string, company_id: string, site_id: string} $user pengguna sesi */
    public function __construct(protected array $user, ?BaseConnection $db = null)
    {
        $this->db = $db ?? db_connect();
    }

    /** Jalankan $fn dalam transaksi; aman bertingkat (StockService, tes). Gagal → rollback dan lempar ulang. */
    protected function tx(callable $fn): mixed
    {
        $this->db->transException(true)->transBegin();

        try {
            $result = $fn();
            $this->db->transCommit();

            return $result;
        } catch (Throwable $e) {
            $this->db->transRollback();
            if ($this->db->transDepth === 0) {
                $this->db->resetTransStatus(); // transStrict: jangan membatalkan transaksi berikutnya di koneksi ini
            }

            throw $e;
        }
    }

    /** Kolom tenant + audit untuk insert. */
    protected function row(array $row): array
    {
        return ['company_id' => $this->user['company_id'], 'site_id' => $this->user['site_id'],
            'created_by' => $this->user['user_id'], 'last_updated_by' => $this->user['user_id']] + $row;
    }

    /** Kolom audit untuk update. */
    protected function touch(array $row): array
    {
        return $row + ['last_update_date' => date('Y-m-d H:i:s'), 'last_updated_by' => $this->user['user_id']];
    }

    protected function audit(string $table, int|string|null $id, string $action, ?array $old = null, ?array $new = null): void
    {
        AuditTrail::log($table, $id, $action, $old, $new, $this->user);
    }

    /** Batch berjalan tambak (dikunci); tidak ada → 409. */
    protected function activeBatch(): array
    {
        return $this->db->query(
            "SELECT * FROM crab_batch_headers_all WHERE company_id = ? AND site_id = ? AND document_status IN ('ACTIVE', 'HARVESTING')
             ORDER BY start_date DESC LIMIT 1 FOR UPDATE",
            [$this->user['company_id'], $this->user['site_id']],
        )->getRowArray() ?? throw new RuleException('NO_ACTIVE_BATCH', 'Belum ada batch berjalan.');
    }

    /** Box aktif tambak ini + rak + siklus aktifnya (baris box dikunci). */
    protected function apartment(string $code): array
    {
        $a = $this->db->query(
            'SELECT a.*, r.rack_code, r.is_quarantine FROM crab_apartments a JOIN crab_racks r ON r.rack_id = a.rack_id
             WHERE a.company_id = ? AND a.site_id = ? AND a.apartment_code = ? AND a.enabled_flag FOR UPDATE OF a',
            [$this->user['company_id'], $this->user['site_id'], strtoupper(trim($code))],
        )->getRowArray() ?? throw new RuleException('APARTMENT_NOT_FOUND', 'Apartemen ' . strtoupper(trim($code)) . ' tidak ditemukan.', 404);
        $a['cycle'] = $this->db->query(
            "SELECT * FROM crab_cycles WHERE apartment_id = ? AND cycle_status IN ('GROWING', 'READY_HARVEST') FOR UPDATE",
            [$a['apartment_id']],
        )->getRowArray();

        return $a;
    }

    /** Rak aktif tambak ini (dikunci). */
    protected function rack(string $code): array
    {
        return $this->db->query(
            'SELECT * FROM crab_racks WHERE company_id = ? AND site_id = ? AND rack_code = ? AND enabled_flag FOR UPDATE',
            [$this->user['company_id'], $this->user['site_id'], $code],
        )->getRowArray() ?? throw new RuleException('RACK_NOT_FOUND', "Rak {$code} tidak ditemukan.", 404);
    }

    /** Minimal box karantina untuk total box: ceil(total × rasio tambak), sisakan ≥ 1 box produksi (sama dengan CH.quarantineTarget). */
    protected function quarantineNeed(int $total): int
    {
        $ratio = (float) $this->db->query(
            'SELECT quarantine_min_ratio FROM hr_organization_units WHERE company_id = ? AND site_id = ?',
            [$this->user['company_id'], $this->user['site_id']],
        )->getRow()->quarantine_min_ratio;

        return max(0, min((int) ceil(round($total * $ratio, 6)), $total - 1));
    }

    /** Satu perubahan struktur rak/box/batch per perusahaan pada satu waktu: hitung karantina & nomor box tertinggi tidak balapan. */
    protected function lock(): void
    {
        $this->db->query('SELECT pg_advisory_xact_lock(hashtext(?))', ['crab_apartments:' . $this->user['company_id']]);
    }

    /** shortcut: gudang fisik pertama tambak; pilih gudang di form bila satu tambak punya lebih dari satu gudang. */
    protected function warehouse(): string
    {
        return $this->db->query(
            'SELECT warehouse_id FROM hr_organization_io WHERE company_id = ? AND site_id = ? AND NOT is_virtual_warehouse AND enabled_flag ORDER BY warehouse_id LIMIT 1',
            [$this->user['company_id'], $this->user['site_id']],
        )->getRow()->warehouse_id ?? throw new RuleException('NO_WAREHOUSE', 'Tambak belum punya gudang pakan.');
    }
}
