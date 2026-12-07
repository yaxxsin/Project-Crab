<?php

namespace App\Controllers\Crab\Ajax;

use App\Controllers\BaseController;
use App\Services\Crab\RuleException;
use Throwable;

/**
 * Dasar aksi tulis /crab/ajax/* (Fase 8). Hak Tambah/Ubah/Hapus sudah dicek MenuAccessFilter dari metode HTTP;
 * di sini: baca JSON, validasi, jalankan service, dan bentuk respons LLD §5.1.
 */
abstract class Action extends BaseController
{
    /** Body JSON sebagai array; body rusak = kosong (validasi yang menolak). */
    protected function input(): array
    {
        try {
            return (array) ($this->request->getJSON(true) ?? []);
        } catch (Throwable) {
            return [];
        }
    }

    /** user_id, company_id, site_id, ... dari sesi (diisi WebAuthFilter dari DB tiap request). */
    protected function user(): array
    {
        return session('user');
    }

    /**
     * Validasi CI4 (pesan di app/Language/en/Validation.php); gagal → RuleException 422 dengan pesan per field.
     *
     * @return array data yang divalidasi
     */
    protected function check(array $rules, ?array $data = null): array
    {
        $data ??= $this->input();
        $v = service('validation')->reset();
        if (! $v->setRules($rules)->run($data)) {
            $errors = $v->getErrors();

            throw new RuleException('VALIDATION', reset($errors), 422, $errors);
        }

        return $data;
    }

    /** Jalankan aksi; RuleException menjadi respons error, selain itu sukses dengan $message. */
    protected function run(callable $action, string|callable $message)
    {
        try {
            $data = $action() ?? [];

            return $this->response->setJSON([
                'error_code' => '200', 'status' => 'success',
                'message'    => is_callable($message) ? $message($data) : $message, 'data' => (object) $data,
            ]);
        } catch (RuleException $e) {
            return $this->response->setStatusCode($e->status)->setJSON([
                'error_code' => $e->errorCode, 'status' => 'error', 'message' => $e->getMessage(), 'data' => $e->errors === [] ? [] : ['errors' => $e->errors],
            ]);
        }
    }
}
