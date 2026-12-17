<?php

declare(strict_types=1);

namespace App\Services\Archive;

/** Penyimpanan arsip foto bukti (Google Drive di produksi). */
interface ArchiveDriver
{
    /** @return array{file_id: string, url: string} @throws \RuntimeException upload gagal (dicoba ulang) */
    public function upload(string $path, string $folder): array;
}
