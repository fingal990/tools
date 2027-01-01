{{--
    新建 / 编辑页的整页布局：页头（返回按钮、标题、「取消返回 / 删除 / 保存」），左边内容卡片，右边「发布与排序」侧栏
    （桌面端滚动时固定在顶部，比窗口高时自己滚动；手机端排在内容下面）。没有底部保存栏。
    组件输出整个 <form>（csrf、PUT 方法、只读提示）。组件上的其他属性（x-data、novalidate、autocomplete、id、class）加在 <form> 上，
    所以表单的 Alpine 状态在左边内容和侧栏里都能用。

    <x-admin.edit-page :title="$editing ? '编辑税率：'.$rate->name : '新增税率'" description="…" :back="route('admin.tax-rates.index')"
                       :action="$editing ? route('admin.tax-rates.update', $rate) : route('admin.tax-rates.store')" :method="$editing ? 'PUT' : 'POST'"
                       :editing="$editing" :readonly="$readonly" :submit="$editing ? '保存修改' : '添加税率'"
                       :delete-form="$canDelete ? 'delete-tax-rate' : null" delete-label="删除税率">
        <x-admin.form-section …> 字段 </x-admin.form-section>
        <x-slot:publish> <x-admin.switch … /> <x-admin.sort-input … /> </x-slot:publish>
        <x-slot:aside> <x-admin.side-card … /> </x-slot:aside>
    </x-admin.edit-page>
    @if ($canDelete) <x-admin.delete-form id="delete-tax-rate" … /> @endif    ← 写在组件后面（表单不能嵌套），只给能删除的管理员输出

    属性：
      title           页面标题（全页唯一的 h1）
      description     标题下面的一句说明（必填）
      back            列表地址：标题左边的返回按钮和「取消返回」都去这里
      action / method 表单地址；method 写 POST 或 PUT（PUT 自动加 @method）
      editing         编辑已有记录（true）还是新建（false），决定状态标签的默认值
      readonly        只读（能看不能改）：页头和侧栏只剩「返回」链接，没有保存和删除；左边内容和 publish 插槽变成禁用的 fieldset，aside 插槽不禁用
      readonlyMessage 只读提示的文字，不传用 x-admin.readonly-notice 的默认文字
      submit          页头保存按钮的文字，默认「保存修改」；新建页传「添加…」
      sideSubmit      侧栏保存按钮的文字，默认同 submit
      deleteForm      删除表单（x-admin.delete-form）的 id；传了才在页头和侧栏显示删除按钮（只读时不显示），确认框由删除表单弹出
      deleteLabel     删除按钮的文字，默认「删除」
      status          「发布与排序」标题右边的状态标签，默认编辑时「已保存」、新建时「新建」
      statusColor     状态标签颜色：emerald、sky、amber、rose、slate，也接受 x-admin.badge 的 success、info、warning、danger、gray；默认编辑时 emerald、新建时 sky
      publishTitle    侧栏第一张卡片的标题，默认「发布与排序」
      wide            左边内容需要更宽时（角色的权限表）：1280 宽以上左右改成 9 : 3，默认 8 : 4
    插槽：
      默认            左边的内容卡片（x-admin.form-section）
      publish         「发布与排序」卡片里的字段（显示开关、排序……），在保存按钮上面
      buttons         侧栏保存按钮下面的其他提交按钮（例如「保存并继续添加」），只读时不显示
      aside           「发布与排序」后面的侧栏卡片（x-admin.side-card）
      headerActions   页头按钮前面的链接（例如「在前台查看」）；只读时也显示，不要放提交按钮
--}}
@props([
    'title', 'description', 'back', 'action', 'method' => 'POST', 'editing' => false, 'readonly' => false, 'readonlyMessage' => null,
    'submit' => '保存修改', 'sideSubmit' => null, 'deleteForm' => null, 'deleteLabel' => '删除',
    'status' => null, 'statusColor' => null, 'publishTitle' => '发布与排序', 'wide' => false,
])
@php
    $method = strtoupper($method);
    // 也接受 x-admin.badge 的颜色名（模型的状态方法返回这种写法，例如 Banner::scheduleStatus、Coupon::adminStatus）
    $statusColor = ['success' => 'emerald', 'info' => 'sky', 'primary' => 'sky', 'warning' => 'amber', 'danger' => 'rose', 'gray' => 'slate'][$statusColor] ?? $statusColor;
    $statusClass = [
        'emerald' => 'border-emerald-200 bg-emerald-50 text-emerald-700',
        'sky' => 'border-sky-200 bg-sky-50 text-sky-700',
        'amber' => 'border-amber-200 bg-amber-50 text-amber-700',
        'rose' => 'border-rose-200 bg-rose-50 text-rose-700',
        'slate' => 'border-slate-200 bg-slate-100 text-slate-600',
    ][$statusColor ?? ($editing ? 'emerald' : 'sky')];
    $deleteClass = 'adm-btn border border-rose-200 bg-rose-50 text-rose-700 hover:bg-rose-100';
    $hasPublish = isset($publish) && $publish->hasActualContent();
@endphp
{{-- 离开页面提醒（unsaved-guard.js）：只读时不加；保存失败回来时表单里是没保存的内容，一打开就算改过 --}}
<form method="POST" action="{{ $action }}" @unless ($readonly) x-unsaved-guard="{{ $errors->any() ? 'true' : 'false' }}" @endunless {{ $attributes->class(['w-full space-y-6']) }}>
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif

    @if ($readonly)
        @if ($readonlyMessage)
            <x-admin.readonly-notice :message="$readonlyMessage" />
        @else
            <x-admin.readonly-notice />
        @endif
    @endif

    <x-admin.page-header :title="$title" :description="$description" :back="$back" class="border-b border-slate-200 pb-4">
        <x-slot:actions>
            {{ $headerActions ?? '' }}
            @if ($readonly)
                <a href="{{ $back }}" class="adm-btn adm-btn-secondary">返回</a>
            @else
                <a href="{{ $back }}" class="adm-btn adm-btn-secondary">取消返回</a>
                @if ($deleteForm)
                    <button type="submit" form="{{ $deleteForm }}" class="{{ $deleteClass }}"><x-admin.icon name="trash" class="h-4 w-4" /> {{ $deleteLabel }}</button>
                @endif
                <button type="submit" class="adm-btn adm-btn-primary"><x-admin.icon name="check" class="h-4 w-4" stroke="2.2" /> {{ $submit }}</button>
            @endif
        </x-slot:actions>
    </x-admin.page-header>

    <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-12">
        <fieldset @disabled($readonly) @class(['min-w-0 space-y-6 lg:col-span-8', 'xl:col-span-9' => $wide])>
            {{ $slot }}
        </fieldset>

        <div @class(['min-w-0 space-y-6 lg:sticky lg:top-0 lg:col-span-4 lg:max-h-[calc(100dvh-68px-4rem)] lg:self-start lg:overflow-y-auto', 'xl:col-span-3' => $wide]) data-edit-sidebar>
            <section class="adm-card space-y-4 p-5">
                <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-3">
                    <h2 class="text-xs font-extrabold tracking-wider text-slate-900 uppercase">{{ $publishTitle }}</h2>
                    <span class="inline-flex shrink-0 items-center rounded-full border px-2 py-0.5 text-[10px] font-bold {{ $statusClass }}">{{ $status ?? ($editing ? '已保存' : '新建') }}</span>
                </div>

                @if ($hasPublish)
                    <fieldset @disabled($readonly) class="min-w-0 space-y-5">
                        {{ $publish }}
                    </fieldset>
                @endif

                <div @class(['space-y-2', 'border-t border-slate-100 pt-4' => $hasPublish])>
                    @if ($readonly)
                        <a href="{{ $back }}" class="adm-btn adm-btn-secondary w-full py-2">返回</a>
                    @else
                        <button type="submit" class="adm-btn adm-btn-primary w-full py-2.5"><x-admin.icon name="check" class="h-4 w-4" stroke="2.2" /> {{ $sideSubmit ?? $submit }}</button>
                        {{ $buttons ?? '' }}
                        <a href="{{ $back }}" class="adm-btn adm-btn-secondary w-full py-2">取消返回</a>
                        @if ($deleteForm)
                            <div class="border-t border-slate-100 pt-2">
                                <button type="submit" form="{{ $deleteForm }}" class="{{ $deleteClass }} w-full py-2"><x-admin.icon name="trash" class="h-4 w-4" /> {{ $deleteLabel }}</button>
                            </div>
                        @endif
                    @endif
                </div>
            </section>

            {{ $aside ?? '' }}
        </div>
    </div>
</form>
