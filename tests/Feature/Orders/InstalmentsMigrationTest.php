<?php

namespace Tests\Feature\Orders;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 分次收款的迁移：已付清的订单回填已收金额，已有的成功付款记下到账时间；可以回滚，生产中的订单回滚成待付款。
 */
class InstalmentsMigrationTest extends TestCase
{
    use DatabaseMigrations;

    private const MIGRATION = 'database/migrations/2027_01_19_000000_add_instalments_to_orders_and_payments_tables.php';

    private const ORDER_COLUMNS = ['source', 'quote_id', 'created_by_admin_id', 'deposit_amount', 'amount_paid', 'deposit_paid_at', 'payment_terms'];

    private const PAYMENT_COLUMNS = ['kind', 'admin_id', 'note', 'received_at'];

    private function insertOrder(string $status, ?string $paidAt, int $total): int
    {
        $id = DB::table('orders')->insertGetId([
            'token' => Str::random(40),
            'email' => 'buyer@example.com',
            'status' => $status,
            'currency' => 'USD',
            'subtotal' => $total,
            'shipping_total' => 0,
            'tax_total' => 0,
            'total' => $total,
            'shipping_address' => json_encode(['first_name' => 'Jane']),
            'shipping_method_name' => 'Sea freight',
            'payment_method' => 'stripe',
            'paid_at' => $paidAt,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('orders')->where('id', $id)->update(['number' => (string) (100000 + $id)]);

        return $id;
    }

    public function test_paid_orders_are_backfilled_and_the_migration_rolls_back(): void
    {
        Artisan::call('migrate:rollback', ['--path' => self::MIGRATION]);

        foreach (self::ORDER_COLUMNS as $column) {
            $this->assertFalse(Schema::hasColumn('orders', $column), $column);
        }
        foreach (self::PAYMENT_COLUMNS as $column) {
            $this->assertFalse(Schema::hasColumn('payments', $column), $column);
        }

        $paid = $this->insertOrder('shipped', '2027-01-10 08:00:00', 4500);
        $pending = $this->insertOrder('pending', null, 2000);
        $succeeded = DB::table('payments')->insertGetId([
            'order_id' => $paid, 'gateway' => 'stripe', 'reference' => 'cs_1', 'amount' => 4500, 'currency' => 'USD', 'status' => 'succeeded',
            'created_at' => '2027-01-10 07:55:00', 'updated_at' => '2027-01-10 08:00:00',
        ]);
        $started = DB::table('payments')->insertGetId([
            'order_id' => $pending, 'gateway' => 'stripe', 'reference' => 'cs_2', 'amount' => 2000, 'currency' => 'USD', 'status' => 'pending',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        Artisan::call('migrate', ['--path' => self::MIGRATION]);

        $orders = DB::table('orders')->orderBy('id')->get()->keyBy('id');
        $this->assertSame([4500, 0], [(int) $orders[$paid]->amount_paid, (int) $orders[$pending]->amount_paid]);
        $this->assertSame(['checkout', 'checkout'], [$orders[$paid]->source, $orders[$pending]->source]);
        $this->assertNull($orders[$paid]->deposit_amount);

        $payments = DB::table('payments')->get()->keyBy('id');
        $this->assertSame(['full', 'full'], [$payments[$succeeded]->kind, $payments[$started]->kind]);
        $this->assertSame('2027-01-10 08:00:00', (string) $payments[$succeeded]->received_at);
        $this->assertNull($payments[$started]->received_at);

        // An order in production goes back to awaiting payment, so the old code can still read it.
        DB::table('orders')->where('id', $pending)->update(['status' => 'in_production', 'deposit_amount' => 600, 'amount_paid' => 600]);
        DB::table('order_status_history')->insert(['order_id' => $pending, 'from_status' => 'pending', 'to_status' => 'in_production', 'created_at' => now()]);

        Artisan::call('migrate:rollback', ['--path' => self::MIGRATION]);

        $this->assertSame('pending', DB::table('orders')->where('id', $pending)->value('status'));
        $this->assertSame('pending', DB::table('order_status_history')->where('order_id', $pending)->value('to_status'));
        foreach (self::ORDER_COLUMNS as $column) {
            $this->assertFalse(Schema::hasColumn('orders', $column), $column);
        }
        $this->assertSame(2, DB::table('payments')->count());
    }
}
