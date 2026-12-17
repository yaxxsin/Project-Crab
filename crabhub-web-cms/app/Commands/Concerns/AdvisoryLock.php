<?php

declare(strict_types=1);

namespace App\Commands\Concerns;

/** Satu proses per perintah penjadwal (dua scheduler/cron tidak berjalan bersamaan). */
trait AdvisoryLock
{
    /** @return bool false = perintah sedang berjalan di proses lain */
    protected function withLock(string $name, callable $fn): bool
    {
        $db = db_connect();
        if ($db->query('SELECT pg_try_advisory_lock(hashtext(?)) AS ok', [$name])->getRow()->ok !== 't') {
            return false;
        }

        try {
            $fn();
        } finally {
            $db->query('SELECT pg_advisory_unlock(hashtext(?))', [$name]);
        }

        return true;
    }

    /** Tambak yang punya batch berjalan, sebagai user penjadwal per tambak. @return list<array{user_id: string, company_id: string, site_id: string}> */
    protected function sites(): array
    {
        return array_map(static fn (array $s): array => ['user_id' => 'SYSTEM'] + $s, db_connect()->query(
            "SELECT DISTINCT company_id, site_id FROM crab_batch_headers_all WHERE document_status IN ('ACTIVE', 'HARVESTING') ORDER BY 1, 2",
        )->getResultArray());
    }

    /** Opsi --date (Y-m-d) atau hari ini; format salah → null. */
    protected function dateOption(array $params): ?string
    {
        $v = (string) (($params['date'] ?? \CodeIgniter\CLI\CLI::getOption('date')) ?? date('Y-m-d'));
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $v);

        return $d !== false && $d->format('Y-m-d') === $v ? $v : null;
    }
}
