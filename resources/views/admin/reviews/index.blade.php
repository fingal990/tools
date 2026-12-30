@use('App\Enums\ReviewStatus')
@php
    $listAdmin = auth('admin')->user();
    $canUpdate = $listAdmin->can('update', App\Models\ProductReview::class);
    $canDelete = $listAdmin->can('deleteAny', App\Models\ProductReview::class);
    $canModerate = $listAdmin->can('moderate', App\Models\ProductReview::class);
    $canBulk = $canModerate || $canDelete;
@endphp
<x-layouts.admin title="商品评价">
    <div class="w-full space-y-6">
        <x-admin.page-header title="商品评价" description="顾客提交的评价先进入待审核，通过后才会显示在商品页并计入评分。" />

        <x-admin.tabs :tabs="$tabs" param="status" default="pending" />

        <x-admin.filter-bar placeholder="搜索评价内容、作者或商品…" :keep="['status']" :filters="['rating']">
            <select name="rating" class="adm-input w-auto min-w-[120px]" onchange="this.form.submit()" aria-label="星级">
                <option value="">全部星级</option>
                @foreach ([5, 4, 3, 2, 1] as $stars)
                    <option value="{{ $stars }}" @selected(request('rating') === (string) $stars)>{{ $stars }} 星</option>
                @endforeach
            </select>
        </x-admin.filter-bar>

        <div x-data="adminBulk(@js($reviews->pluck('id')))">
            {{-- 不带参数打开时显示「待审核」标签 --}}
            <x-admin.table :paginator="$reviews" :empty="$tabs['all'][1] === 0 ? '还没有评价' : '没有待审核的评价'"
                           empty-hint="顾客登录后在商品页提交评价，新评价先出现在「待审核」里，通过后才显示在商品页。">
                <x-slot:toolbar>
                    @if ($canBulk)
                    <x-admin.bulk-bar :delete="$canDelete ? route('admin.reviews.bulk', 'delete') : null" label="条评价">
                        @if ($canModerate)
                        <button type="submit" formaction="{{ route('admin.reviews.bulk', 'approve') }}" data-skip-confirm class="adm-btn adm-btn-success adm-btn-sm"><x-admin.icon name="check" class="h-3.5 w-3.5" stroke="2.4" /> 批量通过</button>
                        <button type="submit" formaction="{{ route('admin.reviews.bulk', 'reject') }}" data-skip-confirm class="adm-btn adm-btn-secondary adm-btn-sm"><x-admin.icon name="x" class="h-3.5 w-3.5" /> 批量拒绝</button>
                        @endif
                    </x-admin.bulk-bar>
                    @endif
                </x-slot:toolbar>
                <x-slot:head>
                    @if ($canBulk)
                        <th class="w-10"><input type="checkbox" @change="toggleAll()" :checked="allSelected" aria-label="全选"></th>
                    @endif
                    <th>商品</th>
                    <th><x-admin.sort-link column="rating" label="评分" :current="$sort" /></th>
                    <th>评价内容</th>
                    <th>作者</th>
                    <th>状态</th>
                    <th><x-admin.sort-link column="created" label="提交时间" :current="$sort" /></th>
                    <th class="w-28 text-right">操作</th>
                </x-slot:head>
                @foreach ($reviews as $review)
                    <tr>
                        @if ($canBulk)
                            <td><input type="checkbox" x-model.number="selected" value="{{ $review->id }}" aria-label="选择这条评价"></td>
                        @endif
                        <td class="max-w-[200px]">
                            @if ($review->product)
                                <a href="{{ route('admin.products.edit', $review->product) }}" class="line-clamp-2 font-semibold text-slate-800 hover:text-sky-700">{{ $review->product->name_zh ?: $review->product->name }}</a>
                            @else
                                <span class="text-slate-400">已删除的商品</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap text-amber-500" title="{{ $review->rating }} 星">{{ str_repeat('★', $review->rating) }}<span class="text-slate-200">{{ str_repeat('★', 5 - $review->rating) }}</span></td>
                        <td class="max-w-md">
                            @if ($review->title)
                                <div class="font-bold text-slate-800">{{ $review->title }}</div>
                            @endif
                            <div class="line-clamp-3 text-slate-600">{{ $review->body }}</div>
                        </td>
                        <td class="whitespace-nowrap">
                            {{ $review->author_name }}
                            @if ($review->is_verified_purchase)
                                <div><x-admin.badge color="success">已购买</x-admin.badge></div>
                            @endif
                        </td>
                        <td><x-admin.badge :color="$review->status->getColor()">{{ $review->status->getLabel() }}</x-admin.badge></td>
                        <td class="whitespace-nowrap text-slate-500">{{ $review->created_at->format('Y-m-d H:i') }}</td>
                        <td>
                            <div class="flex items-center justify-end gap-1">
                                @if ($canModerate && $review->status !== ReviewStatus::Approved)
                                    <form method="POST" action="{{ route('admin.reviews.approve', $review) }}">
                                        @csrf
                                        <button type="submit" class="adm-icon-btn hover:bg-emerald-50 hover:text-emerald-600" title="通过" aria-label="通过"><x-admin.icon name="check" class="h-4 w-4" stroke="2.2" /></button>
                                    </form>
                                @endif
                                @if ($canModerate && $review->status !== ReviewStatus::Rejected)
                                    <form method="POST" action="{{ route('admin.reviews.reject', $review) }}">
                                        @csrf
                                        <button type="submit" class="adm-icon-btn" title="拒绝" aria-label="拒绝"><x-admin.icon name="x" class="h-4 w-4" stroke="2.2" /></button>
                                    </form>
                                @endif
                                @if ($canDelete)
                                    <x-admin.delete-button :action="route('admin.reviews.destroy', $review)" title="删除评价" message="删除后无法恢复，商品评分会重新计算。" />
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-admin.table>
        </div>
    </div>
</x-layouts.admin>
