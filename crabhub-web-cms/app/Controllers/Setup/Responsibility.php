<?php

namespace App\Controllers\Setup;

use App\Controllers\BaseController;

class Responsibility extends BaseController
{
    public function index(): string
    {
        return view('crab/page', ['page' => 'peran', 'menu' => 'profil', 'title' => 'Peran & akses']);
    }
}
