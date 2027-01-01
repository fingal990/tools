<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 分次收款（订金、尾款）和「生产中」状态。
 *
 * orders：source（checkout 网站下单 / admin 后台开单）、quote_id、created_by_admin_id、deposit_amount（分，空 = 不收订金）、
 * amount_paid（已收，分）、deposit_paid_at（订金付清的时间）、payment_terms。paid_at 仍表示「已全部付清」。
 * payments：kind（full 全款 / deposit 订金 / balance 尾款 / partial 部分付款 / unapplied 未计入、需退款）、
 * admin_id（登记的管理员）、note、received_at（到账时间）。
 *
 * 已付清的订单 amount_paid 回填成总额；已有的成功付款的到账时间取它变成成功的时间（updated_at）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('source', 10)->default('checkout')->after('status');
            $table->foreignId('quote_id')->nullable()->after('source')->constrained()->nullOnDelete();
            $table->foreignId('created_by_admin_id')->nullable()->after('quote_id')->constrained('admins')->nullOnDelete();
            $table->unsignedBigInteger('deposit_amount')->nullable()->after('total');
            $table->unsignedBigInteger('amount_paid')->default(0)->after('deposit_amount');
            $table->timestamp('deposit_paid_at')->nullable()->after('paid_at');
            $table->text('payment_terms')->nullable()->after('customer_note');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->string('kind', 10)->default('full')->after('gateway');
            $table->foreignId('admin_id')->nullable()->after('status')->constrained()->nullOnDelete();
            $table->string('note')->nullable()->after('admin_id');
            $table->timestamp('received_at')->nullable()->after('note');
        });

        DB::table('orders')->whereNotNull('paid_at')->update(['amount_paid' => DB::raw('total')]);
        DB::table('payments')->where('status', 'succeeded')->update(['received_at' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        // The old code has no 生产中: those orders go back to awaiting payment (they never expire, expires_at is empty).
        DB::table('orders')->where('status', 'in_production')->update(['status' => 'pending']);
        DB::table('order_status_history')->where('to_status', 'in_production')->update(['to_status' => 'pending']);
        DB::table('order_status_history')->where('from_status', 'in_production')->update(['from_status' => 'pending']);

        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('admin_id');
            $table->dropColumn(['kind', 'note', 'received_at']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('quote_id');
            $table->dropConstrainedForeignId('created_by_admin_id');
            $table->dropColumn(['source', 'deposit_amount', 'amount_paid', 'deposit_paid_at', 'payment_terms']);
        });
    }
};
