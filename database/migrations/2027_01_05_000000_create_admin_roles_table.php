<?php

use App\Enums\RolePreset;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 角色从写死的枚举改成数据库表，权限细化到「模块.动作」。
 * 老账号的 role 字符串转成对应的预设角色，实际权限不变；未知的值按 owner 处理（和原来的列默认值一致）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_roles', function (Blueprint $table) {
            $table->id();
            // 预设角色的标识（owner、manager……）；自定义角色为空
            $table->string('key', 40)->nullable()->unique();
            $table->string('name', 100)->unique();
            $table->string('description', 500)->nullable();
            $table->string('color', 20)->default('gray');
            $table->boolean('is_system')->default(false);
            $table->json('permissions');
            $table->timestamps();
        });

        $now = now();
        $ids = [];

        foreach (RolePreset::cases() as $preset) {
            $attributes = $preset->attributes();
            $ids[$preset->value] = DB::table('admin_roles')->insertGetId([
                ...$attributes,
                'permissions' => json_encode($attributes['permissions']),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        Schema::table('admins', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id')->nullable()->after('is_active');
            $table->timestamp('last_login_at')->nullable()->after('remember_token');
            $table->string('last_login_ip', 45)->nullable()->after('last_login_at');
            $table->string('last_login_user_agent')->nullable()->after('last_login_ip');
        });

        DB::table('admins')->update(['role_id' => $ids[RolePreset::Owner->value]]);

        foreach ($ids as $key => $id) {
            DB::table('admins')->where('role', $key)->update(['role_id' => $id]);
        }

        Schema::table('admins', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id')->nullable(false)->change();
            $table->foreign('role_id')->references('id')->on('admin_roles')->restrictOnDelete();
            $table->dropColumn('role');
        });
    }

    public function down(): void
    {
        Schema::table('admins', function (Blueprint $table) {
            $table->string('role', 20)->default('owner')->after('is_active');
        });

        foreach (DB::table('admin_roles')->whereNotNull('key')->pluck('id', 'key') as $key => $id) {
            DB::table('admins')->where('role_id', $id)->update(['role' => $key]);
        }

        Schema::table('admins', function (Blueprint $table) {
            $table->dropForeign(['role_id']);
            $table->dropColumn(['role_id', 'last_login_at', 'last_login_ip', 'last_login_user_agent']);
        });

        Schema::dropIfExists('admin_roles');
    }
};
