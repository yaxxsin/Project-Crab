<?php

declare(strict_types=1);

namespace App\Services\Crab\Sync;

use App\Libraries\MenuAccess;
use App\Services\Crab\NotificationService;
use App\Services\Crab\RuleException;
use App\Services\Crab\Sync\Handlers\EvidenceMetaHandler;
use App\Services\Crab\Sync\Handlers\FeedingHandler;
use App\Services\Crab\Sync\Handlers\HarvestHandler;
use App\Services\Crab\Sync\Handlers\MortalityHandler;
use App\Services\Crab\Sync\Handlers\StockingHandler;
use App\Services\Crab\Sync\Handlers\StockTransferHandler;
use App\Services\Crab\Sync\Handlers\TaskCompleteHandler;
use App\Services\Crab\Sync\Handlers\TaskLineHandler;
use App\Services\Crab\Sync\Handlers\TransferHandler;
use App\Services\Crab\Sync\Handlers\WaterLogHandler;
use App\Services\Crab\Sync\Handlers\WaterReportHandler;
use App\Services\Crab\Sync\Handlers\WeightSampleHandler;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Exceptions\DatabaseException;
use DateTimeImmutable;
use Throwable;

/**
 * Mesin offline-sync (LLD §6, spec §5.2). Dipakai POST offline-sync dan setiap endpoint transaksi tunggal.
 *
 * Per item, urut ORDER lalu captured_at lalu posisi kiriman:
 *   validasi bentuk → sudah ada di log = hasil lama (kirim ulang = DUPLICATE) → hak menu → handler dalam savepoint.
 *   RuleException kode CONFLICT_CODES (409) → CONFLICT, payload disimpan untuk ditinjau owner; RuleException lain → FAILED;
 *   RetryLater → RETRY_LATER (tidak dicatat, dikirim ulang HP); galat DB karena kiriman sama sedang diproses request lain → DUPLICATE;
 *   galat tak terduga → item ini dan sisanya RETRY_LATER, kiriman berhenti (HP mengulang dengan backoff).
 */
final class SyncService
{
    /** Urutan resmi LLD §6.3. */
    public const ORDER = ['stocking', 'transfer', 'weight_sample', 'mortality', 'harvest', 'stock_transfer', 'feeding',
        'water_log', 'water_report', 'evidence_meta', 'task_line', 'task_complete'];

    /** @var array<string, class-string<Handlers\Handler>> */
    public const HANDLERS = [
        'stocking'      => StockingHandler::class,
        'transfer'      => TransferHandler::class,
        'weight_sample' => WeightSampleHandler::class,
        'mortality'     => MortalityHandler::class,
        'harvest'        => HarvestHandler::class,
        'stock_transfer' => StockTransferHandler::class,
        'feeding'        => FeedingHandler::class,
        'water_log'      => WaterLogHandler::class,
        'water_report'   => WaterReportHandler::class,
        'evidence_meta'  => EvidenceMetaHandler::class,
        'task_line'      => TaskLineHandler::class,
        'task_complete'  => TaskCompleteHandler::class,
    ];

    /** Hak menu mobile per jenis (fnd_resp_role). */
    public const RIGHTS = [
        'stocking' => ['m.tebar', 'I'], 'transfer' => ['m.karantina', 'I'], 'weight_sample' => ['m.tebar', 'I'],
        'mortality' => ['m.mortalitas', 'I'], 'harvest' => ['m.panen', 'I'], 'stock_transfer' => ['m.pakan', 'I'],
        'feeding' => ['m.pakan', 'I'], 'water_log' => ['m.air', 'I'], 'water_report' => ['m.air', 'I'],
        'evidence_meta' => ['m.tugas', 'R'], 'task_line' => ['m.tugas', 'E'], 'task_complete' => ['m.tugas', 'E'],
    ];

    /** Matriks konflik LLD §6.6: disimpan untuk ditinjau, bukan ditolak. */
    public const CONFLICT_CODES = ['APARTMENT_OCCUPIED', 'FEEDING_DUPLICATE', 'STOCK_INSUFFICIENT', 'BATCH_CLOSED'];

    public const MAX_ITEMS     = 50;
    public const SKEW_LATE_SEC = 600;

    private BaseConnection $db;

    /** @var array<string, class-string<Handlers\Handler>> */
    private array $handlers;

    /** @var array<string, bool> */
    private array $refColumn = [];

    /** @var array<string, string> client ref => endpoint asli kiriman */
    private array $endpoints = [];

    /** @param array<string, class-string<Handlers\Handler>>|null $handlers pengganti HANDLERS (tes) */
    public function __construct(private array $user, ?BaseConnection $db = null, ?array $handlers = null)
    {
        $this->db       = $db ?? db_connect();
        $this->handlers = $handlers ?? self::HANDLERS;
        $this->db->transException(true); // galat DB harus dilempar, bukan diam-diam membatalkan commit item
    }

    /** Jenis dari endpoint: '/api/mobile/crab/evidence/meta' → 'evidence_meta'. */
    public static function kind(string $endpoint): string
    {
        return str_replace(['/', '-'], '_', trim(preg_replace('#^/?api/mobile/crab/#', '', $endpoint), '/'));
    }

    /**
     * @param list<mixed> $transactions item {client_reference_id, endpoint, schema_version, captured_at, payload}
     *
     * @return array{results: list<array{client_reference_id: string, sync_status: string, target_id: ?int, error_code: ?string, message: ?string, http: int}>, sync_cursor: string}
     */
    public function process(array $transactions, ?string $deviceTime): array
    {
        $flag    = $this->clockFlag($deviceTime);
        $results = [];
        $queue   = [];
        foreach (array_values($transactions) as $pos => $raw) {
            [$item, $error] = $this->parse($raw, $flag);
            if ($error !== null) {
                $results[$pos] = $error;
            } else {
                $queue[] = [$pos, $item];
            }
        }
        usort($queue, static fn (array $a, array $b): int => [array_search($a[1]->kind, self::ORDER, true), $a[1]->capturedAt, $a[0]]
            <=> [array_search($b[1]->kind, self::ORDER, true), $b[1]->capturedAt, $b[0]]);

        $stopped = false;
        foreach ($queue as [$pos, $item]) {
            if ($stopped) {
                $results[$pos] = self::result($item->clientRef, 'RETRY_LATER', null, 'SERVER_BUSY', 'Server sedang bermasalah; dikirim ulang otomatis.', 503);

                continue;
            }

            try {
                $results[$pos] = $this->one($item);
            } catch (Throwable $e) {
                log_message('error', 'offline-sync {ref}: {msg}', ['ref' => $item->clientRef, 'msg' => $e->getMessage()]);
                $results[$pos] = self::result($item->clientRef, 'RETRY_LATER', null, 'SERVER_BUSY', 'Server sedang bermasalah; dikirim ulang otomatis.', 503);
                $stopped       = true;
            }
        }
        ksort($results);

        return [
            'results'     => array_values($results),
            'sync_cursor' => $this->db->query("SELECT to_char(clock_timestamp(), 'YYYY-MM-DD HH24:MI:SS') AS c")->getRow()->c,
        ];
    }

    /** Hasil satu item; Throwable yang keluar = galat tak terduga (hentikan kiriman). */
    private function one(SyncItem $item): array
    {
        $logged = $this->logged($item->clientRef);
        if ($logged !== null) {
            return $logged;
        }
        $handler = $this->handlers[$item->kind] ?? null;
        if ($handler === null) {
            return $this->final($item, 'FAILED', null, 'UNKNOWN_ENDPOINT', 'Jenis transaksi tidak dikenal.', 404);
        }
        [$menu, $right] = self::RIGHTS[$item->kind];
        if (! str_contains(MenuAccess::rights($this->user['role'] ?? null)[$menu] ?? '', $right)) {
            return $this->final($item, 'FAILED', null, 'FORBIDDEN', 'Anda tidak punya akses untuk aksi ini.', 403);
        }
        $existing = $this->existingTarget($handler, $item->clientRef);
        if ($existing !== null) {
            return $this->final($item, 'DUPLICATE', $existing, null, null, 200, $handler::TARGET);
        }

        $depth = $this->db->transDepth;
        $this->db->transBegin();
        $this->db->query('SAVEPOINT sync_item');

        try {
            $target = (new $handler($this->user, $this->db))->handle($item);
            $this->log($item, 'POSTED', $target, null, null, $handler::TARGET);
            $this->db->query('RELEASE SAVEPOINT sync_item');
            $this->db->transCommit();

            return self::result($item->clientRef, 'POSTED', $target, null, null, 200);
        } catch (RuleException $e) {
            $this->undo($depth);
            $conflict = $e->status === 409 && in_array($e->errorCode, self::CONFLICT_CODES, true);

            return $this->final($item, $conflict ? 'CONFLICT' : 'FAILED', null, $e->errorCode, $e->getMessage(), $e->status);
        } catch (RetryLater $e) {
            $this->undo($depth);

            return self::result($item->clientRef, 'RETRY_LATER', null, 'RETRY_LATER', $e->getMessage(), 409);
        } catch (DatabaseException $e) {
            $this->undo($depth);

            // Kiriman yang sama sedang/sudah di-commit request lain (UNIQUE client_reference_id).
            return $this->logged($item->clientRef) ?? throw $e;
        } catch (Throwable $e) {
            $this->undo($depth);

            throw $e;
        }
    }

    /** Batalkan tulisan item. Galat DB di CI4 sudah membatalkan semua tingkat transaksi; selain itu kembali ke savepoint. */
    private function undo(int $depth): void
    {
        // Service bersarang (StockService transStart) bisa meninggalkan tingkat yang belum ditutup: turunkan sampai tingkat item.
        while ($this->db->transDepth > $depth + 1) {
            $this->db->transRollback();
        }
        if ($this->db->transDepth > $depth) {
            $this->db->query('ROLLBACK TO SAVEPOINT sync_item');
            $this->db->resetTransStatus();
            $this->db->transRollback();
        }
        $this->db->resetTransStatus();
    }

    /** @return array{0: ?SyncItem, 1: ?array} item siap proses, atau hasil FAILED VALIDATION */
    private function parse(mixed $raw, string $flag): array
    {
        $ref = is_array($raw) && is_string($raw['client_reference_id'] ?? null) ? trim($raw['client_reference_id']) : '';
        $fail = static fn (string $msg): array => [null, self::result($ref, 'FAILED', null, 'VALIDATION', $msg, 422)];
        if (! is_array($raw) || $ref === '' || strlen($ref) > 64) {
            return $fail('client_reference_id wajib, maksimal 64 karakter.');
        }
        $at = is_string($raw['captured_at'] ?? null) ? DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $raw['captured_at']) : false;
        if ($at === false || $at->format('Y-m-d H:i:s') !== $raw['captured_at']) {
            return $fail('captured_at wajib berformat YYYY-MM-DD HH:MM:SS.');
        }
        if ($at->getTimestamp() > time() + self::SKEW_LATE_SEC) {
            return $fail('captured_at di masa depan; periksa jam perangkat.');
        }
        if ((int) $at->format('Y') < 2000) { // Postgres menolak tahun 0; galat DB yang selalu berulang akan memblok antrean HP
            return $fail('captured_at tidak masuk akal; periksa jam perangkat.');
        }
        if (($raw['schema_version'] ?? null) !== 1) {
            return $fail('schema_version tidak didukung.');
        }
        if (! is_string($raw['endpoint'] ?? null) || ! is_array($raw['payload'] ?? null)) {
            return $fail('endpoint dan payload wajib.');
        }
        if (str_contains((string) json_encode($raw['payload']), '\\u0000')) { // jsonb & kolom teks Postgres menolak NUL
            return $fail('payload berisi karakter NUL.');
        }

        $this->endpoints[$ref] = substr($raw['endpoint'], 0, 150);

        return [new SyncItem($ref, self::kind($raw['endpoint']), 1, $raw['captured_at'], $raw['payload'], $flag), null];
    }

    /** Jam perangkat menyimpang > 10 menit → entri ditandai LATE; selisih disimpan di registrasi perangkat. */
    private function clockFlag(?string $deviceTime): string
    {
        $t = $deviceTime === null ? false : strtotime($deviceTime);
        if ($t === false) {
            return 'OK';
        }
        $skew = time() - $t;
        if (isset($this->user['device_id'])) {
            $this->db->query(
                'UPDATE crab_device_registrations SET clock_skew_sec = ?, last_sync_at = CURRENT_TIMESTAMP WHERE device_id = ? AND company_id = ?',
                [$skew, $this->user['device_id'], $this->user['company_id']],
            );
        }

        return abs($skew) > self::SKEW_LATE_SEC ? 'LATE' : 'OK';
    }

    /** Hasil kiriman sebelumnya untuk ref ini, atau null. */
    private function logged(string $ref): ?array
    {
        $l = $this->db->query(
            'SELECT sync_status, target_id, error_code, message, resolution FROM crab_sync_logs WHERE client_reference_id = ? AND company_id = ?',
            [$ref, $this->user['company_id']],
        )->getRowArray();
        if ($l === null) {
            return null;
        }
        $target = $l['target_id'] === null ? null : (int) $l['target_id'];

        return match (true) {
            in_array($l['sync_status'], ['POSTED', 'DUPLICATE'], true),
            in_array($l['resolution'], ['ACCEPTED', 'MERGED'], true) => self::result($ref, 'DUPLICATE', $target, null, null, 200),
            $l['resolution'] === 'REJECTED' => self::result($ref, 'FAILED', null, 'REJECTED', 'Ditolak saat ditinjau pemilik.', 422),
            $l['sync_status'] === 'CONFLICT' => self::result($ref, 'CONFLICT', null, $l['error_code'], $l['message'], 409),
            default => self::result($ref, 'FAILED', null, $l['error_code'], $l['message'], 422),
        };
    }

    /** Baris tujuan yang sudah memakai ref ini (log hilang/terpisah), atau null. */
    private function existingTarget(string $handler, string $ref): ?int
    {
        $table = $handler::TARGET;
        $this->refColumn[$table] ??= $this->db->fieldExists('client_reference_id', $table);
        if (! $this->refColumn[$table]) {
            return null;
        }
        // Kolom pertama setiap tabel tujuan adalah PK bigserial.
        $row = $this->db->query("SELECT * FROM {$table} WHERE client_reference_id = ? AND company_id = ?", [$ref, $this->user['company_id']])->getRowArray();

        return $row === null ? null : (int) reset($row);
    }

    /** Catat hasil final (transaksi sendiri) lalu kembalikan hasilnya. */
    private function final(SyncItem $item, string $status, ?int $target, ?string $code, ?string $message, int $http, ?string $table = null): array
    {
        $this->db->transBegin();

        try {
            $this->log($item, $status, $target, $code, $message, $table);
        } catch (DatabaseException $e) { // request lain sudah mencatat ref ini (kiriman ulang bersamaan)
            $this->db->transRollback();
            $this->db->resetTransStatus();

            return $this->logged($item->clientRef) ?? throw $e;
        }
        if ($status === 'CONFLICT') {
            (new NotificationService($this->user, $this->db))->notifyManagers('SYNC_CONFLICT', 'Entri HP perlu ditinjau', $message ?? (string) $code, 'SYNC_LOG', (int) $this->db->insertID());
        }
        $this->db->transCommit();

        return self::result($item->clientRef, $status, $target, $code, $message, $http);
    }

    private function log(SyncItem $item, string $status, ?int $target, ?string $code, ?string $message, ?string $table): void
    {
        $this->db->table('crab_sync_logs')->insert([
            'company_id' => $this->user['company_id'], 'site_id' => $this->user['site_id'], 'client_reference_id' => $item->clientRef,
            'device_id' => $this->user['device_id'] ?? null, 'user_id' => $this->user['user_id'], 'endpoint' => $this->endpoints[$item->clientRef] ?? $item->kind,
            'schema_version' => $item->schemaVersion, 'payload' => json_encode($item->payload, JSON_UNESCAPED_UNICODE), 'captured_at' => $item->capturedAt,
            'sync_status' => $status, 'error_code' => $code, 'message' => $message, 'target_table' => $table, 'target_id' => $target,
            'created_by' => $this->user['user_id'], 'last_updated_by' => $this->user['user_id'],
        ]);
    }

    private static function result(string $ref, string $status, ?int $target, ?string $code, ?string $message, int $http): array
    {
        return ['client_reference_id' => $ref, 'sync_status' => $status, 'target_id' => $target, 'error_code' => $code, 'message' => $message, 'http' => $http];
    }
}
