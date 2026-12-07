<?php

namespace App\Controllers\Crab;

use App\Controllers\BaseController;

class ManualEntry extends BaseController
{
    public function index(): string
    {
        return view('crab/page', ['page' => 'input-manual', 'menu' => 'catatan', 'title' => 'Input manual']);
    }
}
