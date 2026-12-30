<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\Quote;
use Illuminate\Http\Request;
use Illuminate\View\View;

class QuoteController extends Controller
{
    public function index(Request $request): View
    {
        return view('account.quotes', [
            'quotes' => Quote::query()->where('user_id', $request->user()->id)->latest('id')->paginate(20),
        ]);
    }
}
