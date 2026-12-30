<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs out a customer whose account was disabled in the admin (客户管理 → 编辑 → 启用账号).
 * Admin pages share the session and are left alone.
 */
class EnsureCustomerIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('admin.*') || ! $request->hasSession()) {
            return $next($request);
        }

        $user = Auth::guard('web')->user();

        if ($user instanceof User && ! $user->isActive()) {
            Auth::guard('web')->logout();

            // Keep a staff member signed in to the admin in the same browser.
            if (Auth::guard('admin')->check()) {
                $request->session()->regenerate();
            } else {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return redirect()->route('login')->withErrors(['email' => 'This account has been disabled. Please contact us.']);
        }

        return $next($request);
    }
}
