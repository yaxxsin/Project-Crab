<?php

namespace App\Controllers;

use Throwable;

/**
 * GET /health — healthcheck container & uptime monitor (LLD §12). Publik, tanpa sesi; hanya status, tanpa detail error.
 */
class Health extends BaseController
{
    public function index()
    {
        try {
            $db = (bool) db_connect()->query('SELECT 1')->getRow();
        } catch (Throwable) {
            $db = false;
        }
        $writable = is_writable(WRITEPATH);
        $ok       = $db && $writable;

        return $this->response->setStatusCode($ok ? 200 : 503)
            ->setJSON(['status' => $ok ? 'ok' : 'error', 'db' => $db, 'writable' => $writable]);
    }
}
