<?php

declare(strict_types=1);

namespace App\Commands;

use App\Commands\Concerns\AdvisoryLock;
use App\Services\Archive\ArchiveDriver;
use App\Services\Archive\LogArchiveDriver;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Throwable;

/** Tiap 10 menit: foto RECEIVED → arsip (GDrive). Gagal → RETRY, setelah --max-attempts → FAILED. */
class CrabEvidenceGdrive extends BaseCommand
{
    use AdvisoryLock;

    protected $group       = 'Crab';
    protected $name        = 'crab:evidence-gdrive';
    protected $description = 'Arsipkan foto bukti yang sudah diterima ke Google Drive (driver dari config Crab).';
    protected $usage       = 'crab:evidence-gdrive [--limit 20] [--max-attempts 5] [--dry-run]';

    public function run(array $params)
    {
        $limit = max(1, min(200, (int) (($params['limit'] ?? CLI::getOption('limit')) ?? 20)));
        $max   = max(1, (int) (($params['max-attempts'] ?? CLI::getOption('max-attempts')) ?? 5));
        $dry   = array_key_exists('dry-run', $params) || CLI::getOption('dry-run') !== null;
        $ran   = $this->withLock($this->name, function () use ($limit, $max, $dry): void {
            $db   = db_connect();
            $rows = $db->query(
                "SELECT evidence_id, company_id, site_id, local_path, gdrive_attempt_count, captured_at FROM crab_evidences
                 WHERE gdrive_status IN ('PENDING_GDRIVE', 'RETRY') AND upload_status = 'RECEIVED' ORDER BY evidence_id LIMIT ?",
                [$limit],
            )->getResultArray();
            if ($dry) {
                CLI::write(count($rows) . ' foto akan diarsipkan (dry-run, tidak ada perubahan).');

                return;
            }
            $driver = $this->driver();
            $done   = 0;
            foreach ($rows as $r) {
                $attempt = (int) $r['gdrive_attempt_count'] + 1;

                try {
                    $out = $driver->upload(WRITEPATH . $r['local_path'], sprintf('%s/%s/%s', $r['company_id'], $r['site_id'], substr($r['captured_at'], 0, 7)));
                    $db->table('crab_evidences')->where('evidence_id', $r['evidence_id'])->update([
                        'gdrive_status' => 'UPLOADED', 'gdrive_file_id' => $out['file_id'], 'gdrive_url' => $out['url'] === '' ? null : $out['url'],
                        'gdrive_attempt_count' => $attempt, 'gdrive_last_attempt_at' => date('Y-m-d H:i:s'), 'gdrive_uploaded_at' => date('Y-m-d H:i:s'), 'gdrive_error' => null,
                    ]);
                    $done++;
                } catch (Throwable $e) {
                    $db->table('crab_evidences')->where('evidence_id', $r['evidence_id'])->update([
                        'gdrive_status' => $attempt >= $max ? 'FAILED' : 'RETRY', 'gdrive_attempt_count' => $attempt,
                        'gdrive_last_attempt_at' => date('Y-m-d H:i:s'), 'gdrive_error' => mb_substr($e->getMessage(), 0, 1000),
                    ]);
                }
            }
            CLI::write("{$done}/" . count($rows) . ' foto diarsipkan.');
        });
        if (! $ran) {
            CLI::write("{$this->name} sedang berjalan di proses lain; dilewati.");
        }
    }

    private function driver(): ArchiveDriver
    {
        return match (config('Crab')->archiveDriver) {
            'log'   => new LogArchiveDriver(),
            default => throw new \RuntimeException('crab.archiveDriver tidak dikenal: ' . config('Crab')->archiveDriver),
        };
    }
}
