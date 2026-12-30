<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 商品询盘的需求字段（数量、屏幕尺寸、应用场景、期望交期）和顾客上传的附件（图纸、现场照片，存在私有磁盘）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contact_messages', function (Blueprint $table) {
            $table->string('quantity', 60)->nullable()->after('country');
            $table->string('screen_size', 100)->nullable()->after('quantity');
            $table->string('application', 40)->nullable()->after('screen_size');
            $table->string('expected_lead_time', 100)->nullable()->after('application');
        });

        Schema::create('inquiry_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_message_id')->constrained()->cascadeOnDelete();
            $table->string('original_name', 200);
            $table->string('path');
            $table->string('mime', 100)->nullable();
            $table->unsignedInteger('size')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inquiry_attachments');

        Schema::table('contact_messages', function (Blueprint $table) {
            $table->dropColumn(['quantity', 'screen_size', 'application', 'expected_lead_time']);
        });
    }
};
