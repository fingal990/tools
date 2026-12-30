<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 询盘管理：跟进状态（代替「已处理」）、负责人、最后跟进时间和跟进记录。
 * 已有留言：未处理 → 新询盘，已处理 → 跟进中（最后跟进时间 = 处理时间）。回滚时按状态恢复「已处理」。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contact_messages', function (Blueprint $table) {
            $table->string('status', 20)->default('new')->after('source')->index();
            $table->foreignId('assigned_admin_id')->nullable()->after('status')->constrained('admins')->nullOnDelete();
            $table->timestamp('last_activity_at')->nullable()->after('user_agent')->index();
        });

        DB::table('contact_messages')->whereNotNull('handled_at')->update([
            'status' => 'following',
            'last_activity_at' => DB::raw('handled_at'),
        ]);

        Schema::table('contact_messages', function (Blueprint $table) {
            $table->dropIndex(['handled_at']);
            $table->dropColumn('handled_at');
        });

        Schema::create('inquiry_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_message_id')->constrained()->cascadeOnDelete();
            $table->foreignId('admin_id')->nullable()->constrained()->nullOnDelete();
            // note 备注，status 改状态，assign 指派负责人
            $table->string('type', 10)->default('note');
            $table->text('body')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inquiry_notes');

        Schema::table('contact_messages', function (Blueprint $table) {
            $table->timestamp('handled_at')->nullable()->index();
        });

        DB::table('contact_messages')->where('status', '!=', 'new')->update([
            'handled_at' => DB::raw('coalesce(last_activity_at, updated_at)'),
        ]);

        Schema::table('contact_messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('assigned_admin_id');
            $table->dropIndex(['status']);
            $table->dropIndex(['last_activity_at']);
            $table->dropColumn(['status', 'last_activity_at']);
        });
    }
};
