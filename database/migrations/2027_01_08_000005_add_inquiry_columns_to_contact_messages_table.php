<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 客户留言并入询盘：来源（联系页 / 商品页询盘 / 悬浮客服邮件）、关联商品和更多联系方式。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contact_messages', function (Blueprint $table) {
            $table->string('source', 20)->default('contact')->after('id')->index();
            $table->foreignId('product_id')->nullable()->after('source')->constrained()->nullOnDelete();
            $table->string('company', 150)->nullable()->after('email');
            $table->string('phone', 40)->nullable()->after('company');
            $table->string('country', 2)->nullable()->after('phone');
        });
    }

    public function down(): void
    {
        Schema::table('contact_messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('product_id');
            $table->dropColumn(['source', 'company', 'phone', 'country']);
        });
    }
};
