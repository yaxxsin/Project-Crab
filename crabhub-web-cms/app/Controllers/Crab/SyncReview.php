<?php

namespace App\Controllers\Crab;

use App\Controllers\BaseController;

class SyncReview extends BaseController
{
    public function index(): string
    {
        return view('crab/page', ['page' => 'catatan', 'title' => 'Catatan']);
    }
}
