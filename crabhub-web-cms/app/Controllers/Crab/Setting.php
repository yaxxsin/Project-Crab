<?php

namespace App\Controllers\Crab;

use App\Controllers\BaseController;

class Setting extends BaseController
{
    public function index(): string
    {
        return view('crab/page', ['page' => 'profil', 'title' => 'Profil']);
    }
}
