<?php

namespace App\Http\Controllers\Admin;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ⌘K 命令面板的搜索：按权限返回订单、商品、顾客，每类最多 5 条。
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
