<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\Crab\EvidenceService;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * POST /api/mobile/crab/evidence/upload (multipart: client_reference_id, file) — berkas untuk metadata yang sudah di-sync.
 * Metadata sendiri lewat POST evidence/meta atau offline-sync (endpoint evidence/meta).
 */
class CrabEvidence extends ApiController
{
    public function upload(): ResponseInterface
    {
        $ref  = trim((string) $this->request->getPost('client_reference_id'));
        $file = $this->request->getFile('file');
        if ($ref === '' || strlen($ref) > 64) {
            if ($file !== null && is_file($file->getTempName())) {
                @unlink($file->getTempName());
            }

            return $this->fail(422, 'VALIDATION', 'client_reference_id wajib.');
        }

        return $this->run(function () use ($ref, $file): array {
            $this->can('m.tugas', 'R');

            return (new EvidenceService($this->user()))->upload($ref, $file);
        }, 'Foto diterima.');
    }
}
