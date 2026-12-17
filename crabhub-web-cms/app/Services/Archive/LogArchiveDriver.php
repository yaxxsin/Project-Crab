<?php

declare(strict_types=1);

namespace App\Services\Archive;

use RuntimeException;

/** Driver uji: tidak mengirim ke mana pun; hanya mencatat ke log dan mengembalikan id tiruan. */
final class LogArchiveDriver implements ArchiveDriver
{
    public function upload(string $path, string $folder): array
    {
        if (! is_file($path)) {
            throw new RuntimeException('Berkas lokal tidak ada.');
        }
        $id = 'log-' . substr(hash_file('sha256', $path), 0, 8);
        log_message('info', 'archive(log) {folder}/{file} → {id}', ['folder' => $folder, 'file' => basename($path), 'id' => $id]);

        return ['file_id' => $id, 'url' => ''];
    }
}
