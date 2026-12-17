<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Libraries\ApiContext;
use App\Libraries\MenuAccess;
use App\Services\Crab\RuleException;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Dasar controller API mobile: konteks dari token, hak menu MOB (fnd_resp_role), format respons LLD §5.1.
 * Controller tipis; aturan bisnis di app/Services.
 */
abstract class ApiController extends BaseController
{
    protected function user(): array
    {
        return ApiContext::user();
    }

    /** Hak $flag (R/I/E/D) pada menu mobile $menu (mis. 'm.tebar'); tidak punya → 403 FORBIDDEN. */
    protected function can(string $menu, string $flag): void
    {
        if (! str_contains(MenuAccess::rights($this->user()['role'])[$menu] ?? '', $flag)) {
            throw new RuleException('FORBIDDEN', 'Anda tidak punya akses untuk aksi ini.', 403);
        }
    }

    /** Body JSON (atau form) sebagai array. */
    protected function body(): array
    {
        $json = $this->request->getJSON(true);

        return is_array($json) ? $json : $this->request->getPost();
    }

    protected function ok(array|object $data = [], string $message = 'OK', int $status = 200): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON(['error_code' => '200', 'status' => 'success', 'message' => $message, 'data' => (object) $data]);
    }

    protected function fail(int $status, string $code, string $message, array $data = []): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON(['error_code' => $code, 'status' => 'error', 'message' => $message, 'data' => $data]);
    }

    /** Jalankan aksi; RuleException menjadi respons error. */
    protected function run(callable $action, string $message = 'OK'): ResponseInterface
    {
        try {
            return $this->ok($action() ?? [], $message);
        } catch (RuleException $e) {
            return $this->fail($e->status, $e->errorCode, $e->getMessage(), $e->errors === [] ? [] : ['errors' => $e->errors]);
        }
    }
}
