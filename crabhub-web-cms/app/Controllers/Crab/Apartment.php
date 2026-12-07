<?php

namespace App\Controllers\Crab;

use App\Controllers\BaseController;

class Apartment extends BaseController
{
    public function index(): string
    {
        return view('crab/page', ['page' => 'rak', 'menu' => 'budidaya', 'title' => 'Rak & Box']);
    }
}
