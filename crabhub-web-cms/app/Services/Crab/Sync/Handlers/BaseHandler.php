<?php

declare(strict_types=1);

namespace App\Services\Crab\Sync\Handlers;

use App\Services\Crab\RuleException;
use App\Services\Crab\Sync\SyncItem;
use CodeIgniter\Database\BaseConnection;

/** Dasar handler: validasi field payload (aturan sama dengan validasi lokal Flutter, LLD §6.7) dan kolom offline. */
abstract class BaseHandler implements Handler
{
    public function __construct(protected array $user, protected BaseConnection $db)
    {
    }

    /** client_reference_id, device_id, sync_flag untuk baris tujuan. */
    protected function offline(SyncItem $item): array
    {
        return ['client_reference_id' => $item->clientRef, 'device_id' => $this->user['device_id'] ?? null, 'sync_flag' => $item->syncFlag];
    }

    protected static function invalid(string $field, string $message): never
    {
        throw new RuleException('VALIDATION', $message, 422, [$field => $message]);
    }

    protected static function str(array $p, string $field, int $max, bool $required = true): ?string
    {
        $v = $p[$field] ?? null;
        if ($v === null || (is_string($v) && trim($v) === '')) {
            return $required ? self::invalid($field, "{$field} wajib diisi.") : null;
        }
        if (! is_string($v) || mb_strlen(trim($v)) > $max) {
            self::invalid($field, "{$field} harus teks maksimal {$max} karakter.");
        }

        return trim($v);
    }

    /** Angka dalam [min, max] (inklusif), atau eksklusif atas bila $maxExclusive. */
    protected static function num(array $p, string $field, float $min, float $max, bool $required = true, bool $maxExclusive = false): ?float
    {
        $v = $p[$field] ?? null;
        if ($v === null || $v === '') {
            return $required ? self::invalid($field, "{$field} wajib diisi.") : null;
        }
        if (! is_numeric($v) || (float) $v < $min || ($maxExclusive ? (float) $v >= $max : (float) $v > $max)) {
            self::invalid($field, "{$field} harus angka {$min}–{$max}.");
        }

        return (float) $v;
    }

    /** Bobot kepiting 1 g sampai di bawah 5000 g (CHECK DB < 5000). */
    protected static function weight(array $p, string $field, bool $required = true): ?float
    {
        return self::num($p, $field, 1, 5000, $required, true);
    }

    protected static function oneOf(array $p, string $field, array $allowed, bool $required = true): ?string
    {
        $v = $p[$field] ?? null;
        if ($v === null || $v === '') {
            return $required ? self::invalid($field, "{$field} wajib diisi.") : null;
        }

        return in_array($v, $allowed, true) ? $v : self::invalid($field, "{$field} harus salah satu dari: " . implode(', ', $allowed) . '.');
    }

    protected static function id(array $p, string $field, bool $required = true): ?int
    {
        $v = $p[$field] ?? null;
        if ($v === null || $v === '') {
            return $required ? self::invalid($field, "{$field} wajib diisi.") : null;
        }

        return is_int($v) || (is_string($v) && ctype_digit($v)) ? (int) $v : self::invalid($field, "{$field} harus id angka.");
    }

    /**
     * Batch ditutup: entri dengan tanggal ≤ close_date → LATE (atau CONFLICT bila memindah stok/populasi); sesudahnya FAILED.
     *
     * @return string sync_flag untuk baris tujuan
     */
    protected static function closedFlag(array $batch, string $capturedAt, bool $movesStock, string $flag): string
    {
        if (! in_array($batch['document_status'], ['CLOSED', 'CANCELLED'], true)) {
            return $flag;
        }
        if ($batch['close_date'] !== null && substr($capturedAt, 0, 10) <= $batch['close_date']) {
            if ($flag === 'CONFLICT') { // diterima owner dari Catatan › Tinjau
                return 'CONFLICT';
            }

            return $movesStock ? throw new RuleException('BATCH_CLOSED', "Batch {$batch['batch_num']} sudah ditutup; entri menunggu ditinjau pemilik.") : 'LATE';
        }

        throw new RuleException('BATCH_CLOSED', "Batch {$batch['batch_num']} sudah ditutup.", 422);
    }

    /** Batch berjalan di tambak user (ACTIVE/HARVESTING atau ditutup; aturan ditutup lewat closedFlag), dikunci. */
    protected function batch(int $id): array
    {
        return $this->db->query(
            "SELECT * FROM crab_batch_headers_all WHERE batch_header_id = ? AND company_id = ? AND site_id = ? AND document_status <> 'DRAFT' FOR UPDATE",
            [$id, $this->user['company_id'], $this->user['site_id']],
        )->getRowArray() ?? throw new RuleException('BATCH_NOT_FOUND', 'Batch tidak ditemukan.', 404);
    }
}
