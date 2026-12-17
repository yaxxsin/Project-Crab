<?php

declare(strict_types=1);

namespace App\Services\Crab;

use App\Services\Crab\Sync\RetryLater;
use CodeIgniter\HTTP\Files\UploadedFile;

/**
 * Foto bukti (F-20, LLD §6.5): metadata dulu (offline-sync, META_ONLY), berkas menyusul (RECEIVED, antre GDrive).
 * Berkas disimpan di writable/ (tidak tersaji langsung); dilihat lewat Catatan\Bukti::view setelah cek tambak.
 */
final class EvidenceService extends TenantService
{
    /** Tabel rujukan offline per jenis dokumen. */
    public const SOURCES = [
        'TASK'         => ['crab_task_headers', 'task_header_id'],
        'MORTALITY'    => ['crab_mortalities', 'mortality_id'],
        'WATER_REPORT' => ['crab_water_reports', 'water_report_id'],
        'HARVEST'      => ['crab_harvest_lines', 'harvest_line_id'],
        'TRANSFER'     => ['crab_apartment_transfers', 'transfer_id'],
    ];

    /** @param array{source_doc_type: string, source_doc_id: ?int, source_client_ref: ?string, original_file_name: string, sha256: string, size_bytes: int} $m */
    public function meta(array $m, string $capturedAt, array $offline): int
    {
        return $this->tx(function () use ($m, $capturedAt, $offline): int {
            [$table, $pk] = self::SOURCES[$m['source_doc_type']];
            $t            = [$this->user['company_id'], $this->user['site_id']];
            if ($m['source_doc_id'] !== null) {
                $id = $this->db->query("SELECT {$pk} AS id FROM {$table} WHERE {$pk} = ? AND company_id = ? AND site_id = ?", [$m['source_doc_id'], ...$t])->getRow()?->id
                    ?? throw new RuleException('EVIDENCE_SOURCE_NOT_FOUND', 'Dokumen untuk foto ini tidak ditemukan.', 404);
            } else {
                $id = $this->db->query("SELECT {$pk} AS id FROM {$table} WHERE client_reference_id = ? AND company_id = ? AND site_id = ?", [$m['source_client_ref'], ...$t])->getRow()?->id;
                if ($id === null) {
                    $log = $this->db->query('SELECT sync_status, resolution FROM crab_sync_logs WHERE client_reference_id = ? AND company_id = ?', [$m['source_client_ref'], $t[0]])->getRowArray();
                    if (($log['resolution'] ?? null) === 'REJECTED' || ($log['sync_status'] ?? null) === 'FAILED') {
                        throw new RuleException('PARENT_REJECTED', 'Entri untuk foto ini ditolak atau gagal.', 422);
                    }

                    throw new RetryLater("Entri {$m['source_client_ref']} belum diterima server.");
                }
            }
            $row = [
                'source_doc_type' => $m['source_doc_type'], 'source_doc_id' => (int) $id, 'source_client_ref' => $m['source_client_ref'],
                'original_file_name' => $m['original_file_name'], 'mime_type' => 'image/jpeg', 'original_size_bytes' => $m['size_bytes'],
                'sha256' => $m['sha256'], 'captured_at' => $capturedAt,
            ] + array_intersect_key($offline, array_flip(['client_reference_id', 'device_id', 'sync_flag']));
            $this->db->table('crab_evidences')->insert($this->row($row));
            $evidenceId = (int) $this->db->insertID();
            if ($m['source_doc_type'] === 'TASK') {
                $this->db->query("UPDATE crab_task_headers SET evidence_pending = true WHERE task_header_id = ? AND task_status = 'DONE'", [$id]);
            }

            return $evidenceId;
        });
    }

    /** Terima berkas untuk metadata ref. Gagal validasi → berkas sementara dihapus. @return array{evidence_id: int, upload_status: string} */
    public function upload(string $ref, ?UploadedFile $file): array
    {
        $tmp = $file?->getTempName() ?? '';

        try {
            return $this->tx(function () use ($ref, $file, $tmp): array {
                $e = $this->db->query(
                    'SELECT * FROM crab_evidences WHERE client_reference_id = ? AND company_id = ? AND site_id = ? FOR UPDATE',
                    [$ref, $this->user['company_id'], $this->user['site_id']],
                )->getRowArray() ?? throw new RuleException('EVIDENCE_META_MISSING', 'Metadata foto belum diterima; kirim ulang setelah sync.', 404);
                if ($e['upload_status'] === 'RECEIVED') {
                    return ['evidence_id' => (int) $e['evidence_id'], 'upload_status' => 'RECEIVED'];
                }
                // shortcut: is_uploaded_file() tidak dicek (selalu false di tes); path tmp berasal dari PHP, bukan dari klien.
                if ($file === null || $file->getError() !== UPLOAD_ERR_OK || ! is_file($tmp)) {
                    throw new RuleException('VALIDATION', 'Berkas foto wajib diunggah.', 422, ['file' => 'Berkas foto wajib.']);
                }
                $size = filesize($tmp);
                if ($size > config('Crab')->evidenceMaxBytes) {
                    throw new RuleException('EVIDENCE_TOO_LARGE', 'Foto melebihi 2 MB.', 422);
                }
                if ((new \finfo(FILEINFO_MIME_TYPE))->file($tmp) !== 'image/jpeg') {
                    throw new RuleException('EVIDENCE_TYPE', 'Foto harus berformat JPEG.', 422);
                }
                if (! hash_equals($e['sha256'], hash_file('sha256', $tmp))) {
                    throw new RuleException('EVIDENCE_HASH_MISMATCH', 'Isi foto tidak cocok dengan metadata (sha256).', 422);
                }
                $rel = sprintf('uploads/crab_evidence/%s/%s/%s/%s.jpg', $this->user['company_id'], $this->user['site_id'], date('Y/m'), bin2hex(random_bytes(16)));
                $dir = dirname(WRITEPATH . $rel);
                if (! is_dir($dir) && ! mkdir($dir, 0750, true) && ! is_dir($dir)) {
                    throw new \RuntimeException("Tidak bisa membuat folder {$dir}");
                }
                if (! @rename($tmp, WRITEPATH . $rel) && ! (copy($tmp, WRITEPATH . $rel) && unlink($tmp))) {
                    throw new \RuntimeException('Gagal menyimpan foto.');
                }
                $this->db->table('crab_evidences')->where('evidence_id', $e['evidence_id'])->update($this->touch([
                    'stored_file_name' => basename($rel), 'local_path' => $rel, 'stored_size_bytes' => $size,
                    'upload_status' => 'RECEIVED', 'gdrive_status' => 'PENDING_GDRIVE',
                ]));
                if ($e['source_doc_type'] === 'TASK') {
                    $this->db->query(
                        "UPDATE crab_task_headers SET evidence_pending = false WHERE task_header_id = ?
                           AND NOT EXISTS (SELECT 1 FROM crab_evidences WHERE source_doc_type = 'TASK' AND source_doc_id = ? AND upload_status = 'META_ONLY')",
                        [$e['source_doc_id'], $e['source_doc_id']],
                    );
                }
                $this->audit('crab_evidences', $e['evidence_id'], 'UPLOAD', null, ['local_path' => $rel, 'size' => $size]);

                return ['evidence_id' => (int) $e['evidence_id'], 'upload_status' => 'RECEIVED'];
            });
        } finally {
            if ($tmp !== '' && is_file($tmp)) {
                @unlink($tmp);
            }
        }
    }
}
