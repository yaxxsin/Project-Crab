<?php

namespace App\Filters;

use App\Libraries\MenuAccess;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Tolak halaman & endpoint yang tidak ada di hak peran (PRD §3, LLD §3). Dipasang setelah 'auth'.
 * Flag dari metode HTTP: GET = Baca, POST = Tambah, PUT/PATCH = Ubah, DELETE = Hapus — aksi tidak perlu cek sendiri.
 */
class MenuAccessFilter implements FilterInterface
{
    private const FLAG = ['POST' => 'I', 'PUT' => 'E', 'PATCH' => 'E', 'DELETE' => 'D'];

    public function before(RequestInterface $request, $arguments = null)
    {
        $page = MenuAccess::pageForPath($request->getUri()->getPath());
        $flag = self::FLAG[strtoupper($request->getMethod())] ?? 'R';
        if ($page === null || MenuAccess::canPage(session('user')['role'] ?? null, $page, $flag)) {
            return null;
        }

        $response = service('response')->setStatusCode(403);
        if (str_contains($request->getUri()->getPath(), 'crab/ajax/')) {
            return $response->setJSON(['error_code' => 'FORBIDDEN', 'status' => 'error', 'message' => 'Akun Anda tidak punya akses untuk tindakan ini.', 'data' => []]);
        }

        return $response->setBody(view('errors/html/error_403'));
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
