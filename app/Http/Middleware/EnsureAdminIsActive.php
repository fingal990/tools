<?php

namespace App\Http\Middleware;

use App\Models\Admin;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 已停用的管理员账号即使会话仍然有效，也不能再打开后台。
 */
class EnsureAdminIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $admin = $request->user('admin');

        abort_unless($admin instanceof Admin && $admin->is_active, 403, '该管理员账号已停用。');

        return $next($request);
    }
}
