{{-- 商品表单区块：商品图片。 --}}
<x-admin.card id="media" class="adm-section" title="商品图片" description="第一张是主图。最多 {{ App\Http\Requests\Admin\ProductRequest::MAX_IMAGES }} 张。">
    <x-admin.media-picker name="images" :value="$product->images ?? []" multiple :max="App\Http\Requests\Admin\ProductRequest::MAX_IMAGES" alt-name="image_alts" :alts="$product->image_alts ?? []" />
</x-admin.card>
