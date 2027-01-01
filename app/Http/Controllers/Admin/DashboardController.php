<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AdminPermission;
use App\Enums\OrderStatus;
use App\Enums\ReviewStatus;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductReview;
use App\Support\Admin\SetupChecklist;
use App\Support\Admin\TodayTodo;
use App\Support\Money;
use App\Support\SalesReport;
use App\Support\Stats\Stats;
use App\Support\Stats\StatsPeriod;
use App\Support\Stats\StatsReport;
use App\Support\StoreSettings;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * 仪表盘：每个区块按权限显示（销售数据 reports.view，访问统计 statistics.view，待发货 orders.view + orders.ship，商品 products.view）。
 * 开店清单（SetupChecklist）每一步按目标页面的权限显示；「今日待办」（TodayTodo）每一栏按能不能查看询盘、报价单、订单显示。
 */
class DashboardController extends AdminController
{
    private const DAYS = 30;

    public function __invoke(SalesReport $report, StoreSettings $settings, StatsReport $stats, SetupChecklist $setup): View
    {
        $admin = $this->admin();
        $threshold = $settings->lowStockThreshold();

        $can = [
            'reports' => $admin->hasPermission(AdminPermission::ReportsView),
            'statistics' => $admin->hasPermission(AdminPermission::StatisticsView),
            'fulfill' => $admin->hasPermission(AdminPermission::OrdersView) && $admin->hasPermission(AdminPermission::OrdersShip),
            'reviews' => $admin->hasPermission(AdminPermission::ReviewsView),
            'catalog' => $admin->hasPermission(AdminPermission::ProductsView),
        ];

        return view('admin.dashboard', [
            'admin' => $admin,
            'can' => $can,
            'setup' => $setup->steps($admin),
            'todo' => TodayTodo::for($admin),
            'toShipCount' => $can['fulfill'] || $admin->hasPermission(AdminPermission::OrdersView) ? Order::query()->where('status', OrderStatus::Paid)->count() : 0,
            'pendingReviews' => $can['reviews'] ? ProductReview::query()->where('status', ReviewStatus::Pending)->count() : 0,
            'kpis' => $can['reports'] ? $this->kpis($report) : [],
            'visits' => $can['statistics'] ? $this->visits($stats) : [],
            'chart' => $can['reports'] ? $this->chart($report) : null,
            'toShip' => $can['fulfill'] ? Order::query()->where('status', OrderStatus::Paid)->orderBy('paid_at')->limit(5)->get() : collect(),
            'lowStock' => $can['catalog'] ? ProductController::lowStock(Product::query()->active()->with('variants'), $threshold)->orderBy('name')->limit(5)->get() : collect(),
            'threshold' => $threshold,
            'health' => $can['catalog'] ? $this->catalogHealth($threshold) : null,
        ]);
    }

    /**
     * 近 30 天和前 30 天对比。
     *
     * @return list<array{label: string, value: string, change: ?int, hint: string, icon: string, tint: string}>
     */
    private function kpis(SalesReport $report): array
    {
        $now = now();
        $from = $now->copy()->subDays(self::DAYS);
        $previousFrom = $from->copy()->subDays(self::DAYS);

        $revenue = $report->revenue($from, $now);
        $previousRevenue = $report->revenue($previousFrom, $from);
        $orders = $report->orderCount($from, $now);
        $previousOrders = $report->orderCount($previousFrom, $from);
        $average = $orders > 0 ? intdiv($revenue, $orders) : 0;
        $previousAverage = $previousOrders > 0 ? intdiv($previousRevenue, $previousOrders) : 0;
        $customers = $report->newCustomers($from, $now);
        $previousCustomers = $report->newCustomers($previousFrom, $from);

        $change = fn (int $current, int $previous): ?int => $previous === 0 ? null : (int) round(($current - $previous) / $previous * 100);

        return [
            ['label' => '营业额', 'value' => Money::format($revenue), 'change' => $change($revenue, $previousRevenue), 'hint' => $revenue > 0 ? '前 30 天暂无销售数据' : '暂无销售数据', 'icon' => 'money', 'tint' => 'bg-sky-50 text-sky-600 ring-sky-100'],
            ['label' => '已付款订单', 'value' => number_format($orders), 'change' => $change($orders, $previousOrders), 'hint' => '近 30 天', 'icon' => 'cart', 'tint' => 'bg-emerald-50 text-emerald-600 ring-emerald-100'],
            ['label' => '平均客单价', 'value' => Money::format($average), 'change' => $change($average, $previousAverage), 'hint' => '近 30 天', 'icon' => 'receipt', 'tint' => 'bg-indigo-50 text-indigo-600 ring-indigo-100'],
            ['label' => '新增顾客', 'value' => number_format($customers), 'change' => $change($customers, $previousCustomers), 'hint' => '近 30 天注册', 'icon' => 'user-plus', 'tint' => 'bg-amber-50 text-amber-600 ring-amber-100'],
        ];
    }

    /**
     * 访问统计：今天和昨天（统计时区，默认北京时间）。
     *
     * @return list<array{label: string, value: int, hint: string, icon: string, tint: string, tab: string}>
     */
    private function visits(StatsReport $stats): array
    {
        $today = StatsPeriod::preset('today');
        $yesterday = StatsPeriod::preset('yesterday');
        $card = fn (string $label, string $metric, string $field, string $icon, string $tint, string $tab) => [
            'label' => $label,
            'value' => $stats->total($today, $metric)[$field],
            'hint' => '昨天 '.number_format($stats->total($yesterday, $metric)[$field]),
            'icon' => $icon,
            'tint' => $tint,
            'tab' => $tab,
        ];

        return [
            ['label' => '在线访客', 'value' => $stats->onlineCount(), 'hint' => '最近 '.Stats::ONLINE_MINUTES.' 分钟', 'icon' => 'globe', 'tint' => 'bg-emerald-50 text-emerald-600 ring-emerald-100', 'tab' => 'visitors'],
            $card('今天的访客', 'traffic', 'visitors', 'users', 'bg-sky-50 text-sky-600 ring-sky-100', 'overview'),
            $card('今天生成的报价单', 'quote_create', 'count', 'receipt', 'bg-orange-50 text-orange-600 ring-orange-100', 'quotes'),
            $card('今天的 PDF 下载', 'quote_pdf', 'count', 'download', 'bg-rose-50 text-rose-600 ring-rose-100', 'pdf'),
        ];
    }

    /**
     * @return array{labels: list<string>, values: list<float>}
     */
    private function chart(SalesReport $report): array
    {
        $daily = $report->dailyRevenue(self::DAYS);

        return [
            'labels' => array_map(fn (string $date) => substr($date, 5), array_keys($daily)),
            'values' => array_map(fn (int $cents) => round($cents / 100, 2), array_values($daily)),
        ];
    }

    /**
     * @return array{total: int, checks: list<array{label: string, count: int, pct: int, bar: string}>, categories: Collection<int, Category>, max: int}
     */
    private function catalogHealth(int $threshold): array
    {
        $total = Product::query()->count();
        $pct = fn (int $count): int => $total > 0 ? (int) round($count / $total * 100) : 0;

        $active = Product::query()->where('is_active', true)->count();
        $bilingual = Product::query()->whereNotNull('name_zh')->where('name_zh', '!=', '')->count();
        $withImages = Product::query()->whereNotNull('images')->where('images', '!=', '[]')->count();
        $stocked = $total - ProductController::lowStock(Product::query(), $threshold)->count();

        $categories = Category::query()->withCount('products')->orderByDesc('products_count')->limit(8)->get();

        return [
            'total' => $total,
            'checks' => [
                ['label' => '在售商品', 'count' => $active, 'pct' => $pct($active), 'bar' => 'bg-sky-500'],
                ['label' => '有中文名称', 'count' => $bilingual, 'pct' => $pct($bilingual), 'bar' => 'bg-indigo-500'],
                ['label' => '有商品图片', 'count' => $withImages, 'pct' => $pct($withImages), 'bar' => 'bg-amber-500'],
                ['label' => '库存充足（高于 '.$threshold.'）', 'count' => $stocked, 'pct' => $pct($stocked), 'bar' => 'bg-emerald-500'],
            ],
            'categories' => $categories,
            'max' => max(1, (int) $categories->max('products_count')),
        ];
    }
}
