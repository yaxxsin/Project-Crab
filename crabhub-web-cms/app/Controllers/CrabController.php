<?php

namespace App\Controllers;

use App\Services\Crab\PageData;
use App\Services\Crab\RuleException;
use Throwable;

/**
 * Dasar controller halaman CrabHub. Satu controller = satu halaman menu; foldernya = menu induk di sidebar.
 *
 *   Halaman  GET  /<url>              index()  view app/page; isinya digambar public/assets/crab/js/<page>.js
 *   Data     GET  /crab/ajax/<page>   data()   kunci $dataKeys dari PageData, untuk tambak sesi (K-12)
 *   Aksi     POST|PATCH|DELETE /crab/ajax/<page>/…   method aksi di subkelas, dibungkus run()
 *
 * Hak Baca/Tambah/Ubah/Hapus sudah dicek MenuAccessFilter dari metode HTTP sebelum controller jalan.
 * Aturan bisnis ada di App\Services\Crab; controller hanya membaca input, memvalidasi, dan membentuk respons LLD §5.1.
 */
abstract class CrabController extends BaseController
{
    /** Aturan catatan bebas yang dipakai banyak form. */
    protected const NOTE = ['label' => 'Catatan', 'rules' => 'permit_empty|max_length[200]'];

    /** Id halaman = nama berkas public/assets/crab/{js,css}/<page>.* dan segmen /crab/ajax/<page>. */
    protected string $page = '';

    /** Menu induk di sidebar; kosong = halaman utama menu itu sendiri ($page). */
    protected string $menu = '';

    protected string $title = '';

    /** Kunci data halaman (method PageData); disamakan dengan pemakaian di <page>.js. */
    protected array $dataKeys = [];

    public function index(): string
    {
        return view('app/page', ['page' => $this->page, 'menu' => $this->menu ?: $this->page, 'title' => $this->title]);
    }

    /** GET /crab/ajax/<page>?batch=<batch_num> */
    public function data()
    {
        $source = $this->pageData();

        return $this->response->setJSON(array_combine($this->dataKeys, array_map($source->get(...), $this->dataKeys)));
    }

    /** Sumber data baca untuk tambak sesi; ?batch= memilih batch (default: batch berjalan). */
    protected function pageData(): PageData
    {
        $user  = $this->user();
        $batch = $this->request->getGet('batch');

        return new PageData($user['company_id'], $user['site_id'], is_string($batch) ? $batch : null);
    }

    /** user_id, company_id, site_id, … dari sesi (diisi ulang WebAuthFilter dari DB tiap request). */
    protected function user(): array
    {
        return session('user');
    }

    /** Body JSON sebagai array; body rusak = kosong, sehingga validasi yang menolak. */
    protected function input(): array
    {
        try {
            return (array) ($this->request->getJSON(true) ?? []);
        } catch (Throwable) {
            return [];
        }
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

    /** Aturan angka desimal dalam rentang [$min, $max]. */
    protected static function between(string $label, int $min, int $max): array
    {
        return ['label' => $label, 'rules' => "required|decimal|greater_than_equal_to[{$min}]|less_than_equal_to[{$max}]"];
    }

    /** Tolak satu field dengan pesan yang sama di toast dan di field form. */
    protected static function reject(string $field, string $message): never
    {
        throw new RuleException('VALIDATION', $message, 422, [$field => $message]);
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
