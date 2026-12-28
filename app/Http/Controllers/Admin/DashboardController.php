<?php

namespace App\Http\Controllers\Admin;

use Illuminate\View\View;

class DashboardController extends AdminController
{
    public function __invoke(): View
    {
        return view('admin.dashboard', [
            'admin' => $this->admin(),
        ]);
    }
}
