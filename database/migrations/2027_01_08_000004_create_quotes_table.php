<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 在线报价单。summary / items 是生成时的快照，之后改价不影响已生成的报价单。
 * 顾客提交询盘后填上联系信息，状态从 generated 变成 submitted。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotes', function (Blueprint $table) {
            $table->id();
            $table->string('token', 40)->unique();
            $table->string('number', 30)->nullable()->unique();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('generated')->index();
            $table->json('summary');
            $table->json('items');
            $table->unsignedBigInteger('total');
            $table->string('currency', 3);
            $table->string('name', 100)->nullable();
            $table->string('email')->nullable();
            $table->string('company', 150)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('country', 2)->nullable();
            $table->text('message')->nullable();
            $table->text('admin_note')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('submitted_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotes');
    }
};
