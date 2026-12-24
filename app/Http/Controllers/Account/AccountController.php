<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AccountController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('account.index', [
            'user' => $user,
            'defaultAddress' => $user->addresses()->where('is_default', true)->first(),
            'recentOrders' => $user->orders()->limit(5)->get(),
        ]);
    }
}
