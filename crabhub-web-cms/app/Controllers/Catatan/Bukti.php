<?php

declare(strict_types=1);

namespace App\Controllers\Catatan;

use App\Controllers\BaseController;

/** GET /crab/evidence/{id}/view — foto bukti hanya untuk user tambak yang sama; berkas di writable/ tidak tersaji langsung. */
class Bukti extends BaseController
{
    public function view(int $id)
    {
        $user = session('user');
        $e    = db_connect()->query(
            'SELECT local_path, gdrive_url FROM crab_evidences WHERE evidence_id = ? AND company_id = ? AND site_id = ?',
            [$id, $user['company_id'] ?? '', $user['site_id'] ?? ''],
        )->getRowArray();
        if ($e === null) {
            return $this->response->setStatusCode(404);
        }
        $path = $e['local_path'] === null ? null : WRITEPATH . $e['local_path'];
        if ($path === null || ! is_file($path)) {
            return $e['gdrive_url'] !== null ? redirect()->to($e['gdrive_url']) : $this->response->setStatusCode(404);
        }

        return $this->response->setHeader('Content-Type', 'image/jpeg')->setHeader('Cache-Control', 'private, max-age=300')
            ->setHeader('X-Content-Type-Options', 'nosniff')->setBody((string) file_get_contents($path));
    }
}
