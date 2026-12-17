<?php

namespace App\Controllers\Login;

use App\Controllers\BaseController;
use App\Database\Seeds\DevSeeder;
use App\Services\UserAuth;
use DomainException;

/**
 * Login › Masuk & keluar web owner/manajer dari fnd_user (LLD §8). Pekerja lapangan memakai aplikasi mobile.
 *
 *   GET  /login    halaman login (view login/login)
 *   POST /login    cek email + kata sandi (UserAuth), simpan akun di sesi
 *   POST /logout   hapus sesi
 */
class Auth extends BaseController
{
    private const ERRORS = [
        'INVALID_CREDENTIALS' => 'Email atau kata sandi salah.',
        'ACCOUNT_LOCKED'      => 'Terlalu banyak percobaan gagal. Coba lagi dalam ' . UserAuth::LOCK_MINUTES . ' menit.',
        'ACCOUNT_DISABLED'    => 'Akun ini sudah dinonaktifkan. Hubungi owner tambak.',
        'NO_ACCESS'           => 'Akun ini belum punya peran atau tambak. Hubungi owner tambak.',
    ];

    public function login()
    {
        if (session('user')) {
            return redirect()->to('/beranda');
        }

        return view('login/login', ENVIRONMENT === 'development' ? self::demoAccounts() : ['demoAccounts' => [], 'demoPassword' => '']);
    }

    public function attempt()
    {
        $email    = strtolower(trim((string) $this->request->getPost('email')));
        $password = (string) $this->request->getPost('password');

        // Gagal → hanya email yang dibawa balik; withInput() akan menyimpan kata sandi apa adanya di ci_sessions.
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
            return redirect()->back()->with('email', $email)->with('error', 'Masukkan email dan kata sandi yang valid.');
        }

        try {
            $user = (new UserAuth())->attempt($email, $password);
        } catch (DomainException $e) {
            return redirect()->back()->with('email', $email)->with('error', self::ERRORS[$e->getMessage()]);
        }
        if ($user['role'] === 'worker') {
            return redirect()->back()->with('email', $email)->with('error', 'Akun pekerja lapangan masuk lewat aplikasi mobile.');
        }

        session()->regenerate(true);
        session()->set('user', $user);

        return redirect()->to('/beranda');
    }

    public function logout()
    {
        session()->destroy();

        return redirect()->to('/login');
    }

    /** Tombol isi-otomatis di halaman login, hanya development: satu akun contoh DevSeeder per peran. */
    private static function demoAccounts(): array
    {
        $accounts = [];
        foreach (DevSeeder::USERS as [, $email, $resp]) {
            $accounts[$resp] ??= ['email' => $email, 'roleLabel' => ['CRAB_OWNER' => 'Owner', 'CRAB_MANAGER' => 'Manajer', 'CRAB_WORKER' => 'Pekerja'][$resp]];
        }

        return ['demoAccounts' => array_values($accounts), 'demoPassword' => DevSeeder::PASSWORD];
    }
}
