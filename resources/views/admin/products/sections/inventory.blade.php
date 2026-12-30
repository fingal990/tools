{{-- 商品表单区块：库存与物流。 --}}
<x-admin.card id="inventory" class="adm-section" title="库存与物流">
    <div class="grid gap-5 sm:grid-cols-2">
        <x-admin.select name="stock_status" label="库存状态" :options="\App\Enums\StockStatus::options()" :value="$product->stock_status?->value ?? 'in_stock'" required
                        onchange="document.getElementById('stock-mto').value = this.value === 'made_to_order' ? '1' : ''"
                        hint="按订单生产：不限购买数量，下单不扣库存，前台显示 Made to order。" />
        {{-- 只给资料完整度用：按订单生产也算「可以购买」 --}}
        <input type="hidden" id="stock-mto" name="_made_to_order" value="{{ old('stock_status', $product->stock_status?->value) === 'made_to_order' ? '1' : '' }}">
        <x-admin.input name="lead_time" label="交期说明" :value="$product->lead_time" maxlength="150" placeholder="Ships within 15 days" hint="按订单生产时显示在价格下方（英文）。" />
        <x-admin.input name="quantity" label="库存数量" type="number" :value="$product->quantity" hint="商品有规格时，以各规格的库存为准。" />
        <x-admin.input name="weight" label="重量" type="number" min="0" :value="$product->weight" suffix="克" hint="按重量计算运费。" />
    </div>
</x-admin.card>
