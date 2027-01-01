<?php

namespace App\Http\Controllers\Admin;

use App\Models\ContactMessage;
use App\Models\Order;
use App\Models\Product;
use App\Models\Quote;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ⌘K 命令面板的搜索：按权限（各自的 viewAny）返回订单、报价单、询盘、商品、顾客，每类最多 5 条。
 * 报价单搜单号、姓名、邮箱、公司；询盘搜姓名、邮箱、公司、电话。
 */
class SearchController extends AdminController
{
    private const LIMIT = 5;

    public function __invoke(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('q', ''));

        if (mb_strlen($term) < 2) {
            return response()->json(['results' => []]);
        }

        $admin = $this->admin();
        $like = '%'.addcslashes($term, '%_\\').'%';
        $results = [];

        if ($admin->can('viewAny', Order::class)) {
            $number = ltrim($term, '#');
            $orders = Order::query()
                ->where(fn (Builder $q) => $q->where('number', 'like', addcslashes($number, '%_\\').'%')->orWhere('email', 'like', $like))
                ->latest('id')->limit(self::LIMIT)->get();

            foreach ($orders as $order) {
                $results[] = [
                    'group' => '订单',
                    'label' => '#'.$order->number,
                    'sub' => $order->email.' · '.$order->status->getLabel().' · '.Money::format($order->total),
                    'url' => route('admin.orders.show', $order),
                ];
            }
        }

        if ($admin->can('viewAny', Quote::class)) {
            $quotes = Quote::query()
                ->where(fn (Builder $q) => $q->where('number', 'like', $like)->orWhere('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('company', 'like', $like))
                ->latest('id')->limit(self::LIMIT)->get();

            foreach ($quotes as $quote) {
                $results[] = [
                    'group' => '报价单',
                    'label' => (string) $quote->number,
                    'sub' => implode(' · ', array_filter([$quote->name, $quote->company ?: $quote->email, $quote->status->shortLabel(), Money::format($quote->total)])),
                    'url' => route('admin.quotes.show', $quote),
                ];
            }
        }

        if ($admin->can('viewAny', ContactMessage::class)) {
            $inquiries = ContactMessage::query()
                ->where(fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('company', 'like', $like)->orWhere('phone', 'like', $like))
                ->latest('id')->limit(self::LIMIT)->get();

            foreach ($inquiries as $inquiry) {
                $results[] = [
                    'group' => '询盘',
                    'label' => $inquiry->name,
                    'sub' => implode(' · ', array_filter([$inquiry->company ?: $inquiry->email, $inquiry->status->label(), $inquiry->created_at?->format('Y-m-d')])),
                    'url' => route('admin.contact-messages.show', $inquiry),
                ];
            }
        }

        if ($admin->can('viewAny', Product::class)) {
            $products = Product::query()
                ->where(fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('name_zh', 'like', $like)->orWhere('sku', 'like', $like))
                ->orderBy('name')->limit(self::LIMIT)->get();

            foreach ($products as $product) {
                $results[] = [
                    'group' => '商品',
                    'label' => $product->name_zh ?: $product->name,
                    'sub' => trim(($product->name_zh ? $product->name : '').($product->sku ? ' · '.$product->sku : ''), ' ·'),
                    'url' => route('admin.products.edit', $product),
                ];
            }
        }

        if ($admin->can('viewAny', User::class)) {
            $customers = User::query()
                ->where(fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('email', 'like', $like))
                ->orderBy('name')->limit(self::LIMIT)->get();

            foreach ($customers as $customer) {
                $results[] = [
                    'group' => '顾客',
                    'label' => $customer->name,
                    'sub' => $customer->email,
                    'url' => route('admin.customers.show', $customer),
                ];
            }
        }

        return response()->json(['results' => $results]);
    }
}
