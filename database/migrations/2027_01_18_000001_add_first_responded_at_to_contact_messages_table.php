<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 询盘的首次回复时间：第一次在后台「回复客户」成功发出（或点了「我已回复」）的时间。报价单在 2027_01_17_000000 里已经有这一列。
 * 以前的询盘留空（不知道当时什么时候回复的）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contact_messages', function (Blueprint $table) {
            $table->timestamp('first_responded_at')->nullable()->after('last_activity_at');
        });
    }

    public function down(): void
    {
        Schema::table('contact_messages', function (Blueprint $table) {
            $table->dropColumn('first_responded_at');
        });
    }
};
