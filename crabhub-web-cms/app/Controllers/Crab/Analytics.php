<?php

namespace App\Controllers\Crab;

use App\Controllers\BaseController;

class Analytics extends BaseController
{
    public function index(): string
    {
        return view('crab/page', ['page' => 'analitik', 'title' => 'Analitik']);
    }
}
