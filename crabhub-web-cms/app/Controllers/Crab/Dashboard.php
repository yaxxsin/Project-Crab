<?php

namespace App\Controllers\Crab;

use App\Controllers\BaseController;

class Dashboard extends BaseController
{
    public function index(): string
    {
        return view('crab/page', ['page' => 'beranda', 'title' => 'Beranda']);
    }
}
