<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 后台创建和编辑客户账号：电话、公司、国家、内部备注（只后台可见）、启用状态、邀请时间，
 * 以及邀请链接的令牌表（和重置密码的令牌分开，有效期 7 天）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 32)->nullable()->after('email');
            $table->string('company')->nullable()->after('phone');
            $table->char('country_code', 2)->nullable()->after('company');
            $table->text('admin_note')->nullable()->after('country_code');
            $table->boolean('is_active')->default(true)->after('admin_note');
            // 后台发了邀请、客户还没有设置密码
            $table->timestamp('invited_at')->nullable()->after('is_active');
        });

        Schema::create('customer_invitation_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_invitation_tokens');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['phone', 'company', 'country_code', 'admin_note', 'is_active', 'invited_at']);
        });
    }
};
