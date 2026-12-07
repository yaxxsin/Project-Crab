<?php

namespace App\Controllers\Crab;

use App\Controllers\BaseController;

class Stock extends BaseController
{
    public function index(): string
    {
        return view('crab/page', ['page' => 'pakan', 'title' => 'Pakan']);
    }
}
