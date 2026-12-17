<?php

declare(strict_types=1);

namespace App\Services\Crab\Sync\Handlers;

use App\Services\Crab\EvidenceService;
use App\Services\Crab\Sync\SyncItem;

/**
 * Metadata foto: payload {source_doc_type, source_doc_id | source_client_ref, original_file_name, sha256, size_bytes, mime_type}.
 * Berkas dikirim sesudahnya ke POST evidence/upload dengan client_reference_id yang sama.
 */
final class EvidenceMetaHandler extends BaseHandler
{
    public const TARGET = 'crab_evidences';

    public function handle(SyncItem $item): int
    {
        $p   = $item->payload;
        $sha = self::str($p, 'sha256', 64);
        if (! preg_match('/^[0-9a-f]{64}$/', $sha)) {
            self::invalid('sha256', 'sha256 harus 64 karakter heksadesimal kecil.');
        }
        $id  = self::id($p, 'source_doc_id', false);
        $ref = self::str($p, 'source_client_ref', 64, false);
        if (($id === null) === ($ref === null)) {
            self::invalid('source_doc_id', 'Isi source_doc_id atau source_client_ref (salah satu).');
        }

        $type = self::oneOf($p, 'source_doc_type', array_keys(EvidenceService::SOURCES));
        if ($type === 'TASK' && $id === null) {
            self::invalid('source_doc_id', 'Foto tugas wajib source_doc_id (task_header_id).');
        }

        return (new EvidenceService($this->user, $this->db))->meta([
            'source_doc_type'    => $type,
            'source_doc_id'      => $id,
            'source_client_ref'  => $ref,
            'original_file_name' => self::str($p, 'original_file_name', 255),
            'sha256'             => $sha,
            'size_bytes'         => (int) self::num($p, 'size_bytes', 1, config('Crab')->evidenceMaxBytes),
            'mime_type'          => self::oneOf($p, 'mime_type', ['image/jpeg']),
        ], $item->capturedAt, $this->offline($item));
    }
}
