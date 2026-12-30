{{-- 商品列表的"导入 / 导出"下拉菜单和导入弹窗。导出要 products.export，导入要 products.import。 --}}
@php
    $canExport = auth('admin')->user()->can('export', App\Models\Product::class);
    $canImport = auth('admin')->user()->can('import', App\Models\Product::class);
@endphp
@if ($canExport || $canImport)
<div class="relative" x-data="{ menu: false }" @click.outside="menu = false" @keydown.escape="menu = false">
    <button type="button" class="adm-btn adm-btn-secondary" @click="menu = !menu" :aria-expanded="menu" aria-haspopup="menu">
        <x-admin.icon name="up-down" class="h-4 w-4 text-slate-400" /> 导入 / 导出 <x-admin.icon name="down" class="h-3 w-3" stroke="2" />
    </button>
    <div x-show="menu" x-cloak x-transition.origin.top.right role="menu" class="absolute right-0 z-30 mt-2 w-56 rounded-xl border border-slate-200 bg-white p-1.5 shadow-xl">
        @if ($canExport)
        <a href="{{ route('admin.products.export', 'products') }}" role="menuitem" class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"><x-admin.icon name="download" class="h-4 w-4 text-slate-400" /> 导出商品（CSV）</a>
        <a href="{{ route('admin.products.export', 'variants') }}" role="menuitem" class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"><x-admin.icon name="download" class="h-4 w-4 text-slate-400" /> 导出规格（CSV）</a>
        @endif
        @if ($canImport)
            @if ($canExport)<div class="my-1 border-t border-slate-100"></div>@endif
            <button type="button" role="menuitem" class="flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-left text-xs font-semibold text-slate-700 hover:bg-slate-50" @click="menu = false; $dispatch('open-modal', 'import-products')"><x-admin.icon name="upload" class="h-4 w-4 text-slate-400" /> 导入商品（CSV）</button>
            <button type="button" role="menuitem" class="flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-left text-xs font-semibold text-slate-700 hover:bg-slate-50" @click="menu = false; $dispatch('open-modal', 'import-variants')"><x-admin.icon name="upload" class="h-4 w-4 text-slate-400" /> 导入规格（CSV）</button>
        @endif
    </div>
</div>
@endif

@if ($canImport)
    @foreach (['products' => '导入商品', 'variants' => '导入规格'] as $type => $title)
        <x-admin.modal :name="'import-'.$type" :title="$title"
                       description="按 SKU 匹配：已有的商品会被更新，新的 SKU 会新建。空白单元格保留原来的值。建议先导出一份，按导出的列来填写。"
                       :show="$errors->import->any() && old('type') === $type">
            <form method="POST" action="{{ route('admin.products.import') }}" enctype="multipart/form-data" class="space-y-4" x-data="{ busy: false }" @submit="busy = true">
                @csrf
                <input type="hidden" name="type" value="{{ $type }}">
                <x-admin.field name="file" label="CSV 文件（UTF-8，最大 10 MB）" bag="import">
                    <input type="file" name="file" accept=".csv,text/csv,text/plain" required class="block w-full text-xs text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-slate-900 file:px-3 file:py-2 file:text-xs file:font-bold file:text-white">
                </x-admin.field>
                <p class="text-[11px] text-slate-400">在 Excel 里修改后，另存为「CSV UTF-8」格式再导入。最多 10,000 行；有问题的行会跳过，并在结果里列出行号。</p>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" class="adm-btn adm-btn-secondary" @click="$dispatch('close-modal', 'import-{{ $type }}')">取消</button>
                    <button type="submit" class="adm-btn adm-btn-primary" :disabled="busy" x-text="busy ? '正在导入…' : '开始导入'">开始导入</button>
                </div>
            </form>
        </x-admin.modal>
    @endforeach
@endif
