{{--
    表单底部的保存栏，滚动时固定在窗口底部。必须是 <form> 里的最后一个元素（负外边距抵消 .adm-main 的 p-4 / sm:p-8，贴住底边）。
    只用在店铺设置页和新建商品向导；新增 / 编辑页用 x-admin.edit-page（页头和侧栏的保存按钮）。
    <x-admin.form-actions submit="保存全部设置" note="所有标签里的修改会一起保存。" :readonly="$readonly" />
    deleteForm：主表单外面 x-admin.delete-form 的 id，删除按钮显示在左边。
    插槽：放在主按钮前面的其他提交按钮（例如「保存并继续添加」）。
    submitName / submitValue：主按钮自己提交的 name=value（例如新建商品向导最后一步的「上架」publish=1）。
    只读时不显示删除、插槽和主按钮，「取消」变成「返回」；只读又没有 cancel 时整栏不显示。
--}}
@props(['submit' => '保存', 'submitName' => null, 'submitValue' => null, 'cancel' => null, 'readonly' => false, 'note' => null, 'deleteForm' => null, 'deleteLabel' => '删除'])
@unless ($readonly && ! $cancel)
    <div {{ $attributes->class(['adm-form-actions sticky -bottom-4 z-20 -mx-4 -mb-4 border-t border-slate-200 bg-white/90 px-4 py-3 backdrop-blur sm:-bottom-8 sm:-mx-8 sm:-mb-8 sm:px-8']) }}>
        <div class="flex items-center gap-3">
            @if ($deleteForm && ! $readonly)
                <button type="submit" form="{{ $deleteForm }}" class="adm-btn adm-btn-ghost text-rose-600 hover:bg-rose-50">
                    <x-admin.icon name="trash" class="h-4 w-4" /> {{ $deleteLabel }}
                </button>
            @endif
            <div class="ml-auto flex items-center gap-2 sm:gap-3">
                @if ($note)
                    <p class="hidden text-xs text-slate-500 sm:block">{{ $note }}</p>
                @endif
                @if ($cancel)
                    <a href="{{ $cancel }}" class="adm-btn adm-btn-secondary">{{ $readonly ? '返回' : '取消' }}</a>
                @endif
                @unless ($readonly)
                    {{ $slot }}
                    <button type="submit" @if ($submitName) name="{{ $submitName }}" value="{{ $submitValue }}" @endif class="adm-btn adm-btn-primary">{{ $submit }}</button>
                @endunless
            </div>
        </div>
    </div>
@endunless
