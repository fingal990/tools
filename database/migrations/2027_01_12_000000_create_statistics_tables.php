<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 报表 → 访问统计：匿名的浏览和操作记录（保留 90 天）、在线访客、按天汇总（一直保留）。
 * 不保存 IP，访客用每天更换的匿名编号区分；day 是统计时区（默认北京时间）的日期。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stat_events', function (Blueprint $table) {
            $table->id();
            $table->dateTime('occurred_at');
            $table->date('day');
            $table->char('visitor', 32);
            $table->boolean('is_entry')->default(false);
            $table->string('type', 30);
            $table->string('path', 255)->default('/');
            $table->string('route', 60)->nullable();
            $table->string('subject_type', 20)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->string('source', 12)->default('direct');
            $table->string('source_name', 60)->nullable();
            $table->string('referrer_host', 120)->nullable();
            $table->string('campaign', 100)->nullable();
            $table->char('country', 2)->nullable();
            $table->string('device', 10)->default('desktop');
            $table->string('browser', 20)->default('Other');
            $table->string('term', 100)->nullable();
            $table->unsignedInteger('results')->nullable();

            $table->index('day');
            $table->index(['type', 'day']);
            $table->index(['day', 'visitor']);
            $table->index(['subject_type', 'subject_id']);
        });

        Schema::create('stat_online_visitors', function (Blueprint $table) {
            $table->char('visitor', 32)->primary();
            $table->dateTime('last_seen_at')->index();
            $table->string('path', 255)->default('/');
            $table->char('country', 2)->nullable();
            $table->string('device', 10)->default('desktop');
            $table->string('source', 12)->default('direct');
            $table->string('source_name', 60)->nullable();
        });

        Schema::create('stat_daily', function (Blueprint $table) {
            $table->id();
            $table->date('day');
            $table->string('metric', 30);
            $table->string('dimension', 20)->default('');
            // Byte-exact on MySQL, so keys that differ only in case or accents never collide.
            $key = $table->string('key', 191)->default('');

            if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                $key->collation('utf8mb4_bin');
            }

            $table->unsignedInteger('count')->default(0);
            $table->unsignedInteger('visitors')->default(0);

            $table->unique(['day', 'metric', 'dimension', 'key']);
            $table->index(['metric', 'dimension', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stat_daily');
        Schema::dropIfExists('stat_online_visitors');
        Schema::dropIfExists('stat_events');
    }
};
