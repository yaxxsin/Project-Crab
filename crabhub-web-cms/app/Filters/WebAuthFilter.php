<?php

namespace App\Filters;

use App\Services\UserAuth;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Halaman web owner/manager wajib login (LLD §3). Akun dibaca ulang tiap request: akun yang dinonaktifkan atau dicabut
 * peran/tambaknya langsung keluar (F-10), dan perubahan peran langsung berlaku.
 */
class WebAuthFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $user  = session('user');
        $fresh = isset($user['user_id']) ? (new UserAuth())->sessionUser($user['user_id']) : null;

        if ($fresh === null || $fresh['role'] === 'worker') {
            session()->remove('user');

            return redirect()->to('/login');
        }
        if ($fresh !== $user) {
            session()->set('user', $fresh);
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}
