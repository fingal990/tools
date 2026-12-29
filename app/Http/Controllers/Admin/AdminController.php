<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

/**
 * 后台控制器基类。每个动作都要先 authorize()，权限来自 app/Policies 和数据库里的角色（admin_roles）。
 */
abstract class AdminController extends Controller
{
    use AuthorizesRequests;

    protected function admin(): Admin
    {
        $admin = auth('admin')->user();

        abort_unless($admin instanceof Admin, 403);

        return $admin;
    }
}
