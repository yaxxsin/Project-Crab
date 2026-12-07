<?php

namespace App\Controllers\Crab;

use App\Controllers\BaseController;

class Batch extends BaseController
{
    public function index(): string
    {
        return view('crab/page', ['page' => 'budidaya', 'title' => 'Budidaya']);
    }
}
