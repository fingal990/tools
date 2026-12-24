<?php

namespace App\Support;

use App\Models\Order;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Sales figures for the admin dashboard. Amounts are in cents.
 */
class SalesReport
{
    public function revenue(CarbonInterface $from, CarbonInterface $to): int
    {
        return (int) $this->orders($from, $to)->sum('total');
    }

    public function orderCount(CarbonInterface $from, CarbonInterface $to): int
    {
        return $this->orders($from, $to)->count();
    }

    public function newCustomers(CarbonInterface $from, CarbonInterface $to): int
    {
        return User::query()->whereBetween('created_at', [$from, $to])->count();
    }

    /**
     * Revenue per day for the last $days days, oldest first: 'Y-m-d' => cents.
     *
     * @return array<string, int>
     */
    public function dailyRevenue(int $days): array
    {
        $start = CarbonImmutable::today()->subDays($days - 1);
        $totals = array_fill_keys(
            array_map(fn (int $offset) => $start->addDays($offset)->toDateString(), range(0, $days - 1)),
            0,
        );

        $orders = $this->orders($start, now())->get(['paid_at', 'total']);

        foreach ($orders as $order) {
            $totals[$order->paid_at->toDateString()] += $order->total;
        }

        return $totals;
    }

    /**
     * @return Builder<Order>
     */
    private function orders(CarbonInterface $from, CarbonInterface $to): Builder
    {
        return Order::query()->revenue()->whereBetween('paid_at', [$from, $to]);
    }
}
