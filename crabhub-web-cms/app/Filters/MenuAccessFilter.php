<?php

namespace App\Filters;

use App\Libraries\MenuAccess;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/** Tolak halaman & endpoint data yang tidak ada di hak baca peran (PRD §3, LLD §3). Dipasang setelah 'auth'. */
class MenuAccessFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $page = MenuAccess::pageForPath($request->getUri()->getPath());
        if ($page === null || MenuAccess::canPage(session('user')['role'] ?? null, $page)) {
            return null;
        }

        $response = service('response')->setStatusCode(403);
        if (str_contains($request->getUri()->getPath(), 'crab/ajax/')) {
            return $response->setJSON(['message' => 'Akun Anda tidak punya akses ke data ini.']);
        }

        return $response->setBody(view('errors/html/error_403'));
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
