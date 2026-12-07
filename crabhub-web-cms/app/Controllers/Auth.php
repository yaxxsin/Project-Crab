<?php

namespace App\Controllers;

/**
 * Login web owner/manager.
 * shortcut: akun dari app/Data/stub/users.json dengan satu sandi demo; ganti dengan tabel fnd_users + password_verify() di tahap backend.
 */
class Auth extends BaseController
{
    private const DEMO_PASSWORD = 'crabhub-demo';

    /** Sandi demo ada di git: login stub hanya untuk mesin dev & tes, tidak pernah di server. */
    public static function stubLoginAllowed(string $env = ENVIRONMENT): bool
    {
        return in_array($env, ['development', 'testing'], true);
    }

    public function login()
    {
        if (session('user')) {
            return redirect()->to('/beranda');
        }

        return view('auth/login', [
            'demoAccounts' => ENVIRONMENT === 'development' ? $this->accounts() : [],
            'demoPassword' => self::DEMO_PASSWORD,
        ]);
    }

    public function attempt()
    {
        if (! self::stubLoginAllowed()) {
            return redirect()->back()->with('error', 'Login belum tersedia di lingkungan ini.');
        }

        $email    = strtolower(trim((string) $this->request->getPost('email')));
        $password = (string) $this->request->getPost('password');

        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
            return redirect()->back()->withInput()->with('error', 'Masukkan email dan kata sandi yang valid.');
        }

        $user = null;
        foreach ($this->accounts() as $a) {
            if ($a['email'] === $email) {
                $user = $a;
            }
        }

        if ($user === null || ! hash_equals(self::DEMO_PASSWORD, $password)) {
            return redirect()->back()->withInput()->with('error', 'Email atau kata sandi salah.');
        }
        if ($user['role'] === 'worker') {
            return redirect()->back()->withInput()->with('error', 'Akun pekerja lapangan masuk lewat aplikasi mobile.');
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

    private function accounts(): array
    {
        return json_decode(file_get_contents(APPPATH . 'Data/stub/users.json'), true);
    }
}
