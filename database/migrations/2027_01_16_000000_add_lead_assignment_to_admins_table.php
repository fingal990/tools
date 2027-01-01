<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 新线索轮流分配：admins 加「接收新线索」「暂停接单」和上次分到线索的时间（微秒，同一秒里连续分配也能轮到下一个人）。
 * inquiry_notes.type 放宽到 12 个字符，容得下 auto_assign（系统自动分配）。
 * 回滚时 auto_assign 记录改成普通的 assign 记录，再把 type 改回 10 个字符。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admins', function (Blueprint $table) {
            $table->boolean('receives_leads')->default(false)->after('is_active');
            $table->boolean('leads_paused')->default(false)->after('receives_leads');
            $table->timestamp('last_lead_assigned_at', 6)->nullable()->after('leads_paused');
        });

        Schema::table('inquiry_notes', function (Blueprint $table) {
            $table->string('type', 12)->default('note')->change();
        });
    }

    public function down(): void
    {
        // 跟进记录表可能已经随更早的迁移回滚掉了
        if (Schema::hasTable('inquiry_notes')) {
            DB::table('inquiry_notes')->where('type', 'auto_assign')->update(['type' => 'assign']);

            Schema::table('inquiry_notes', function (Blueprint $table) {
                $table->string('type', 10)->default('note')->change();
            });
        }

        Schema::table('admins', function (Blueprint $table) {
            $table->dropColumn(['receives_leads', 'leads_paused', 'last_lead_assigned_at']);
        });
    }
};
