{{--
    中文输入项的外层。前台未开启中文（STOREFRONT_LOCALES 不含 zh_CN）时隐藏，
    但输入框仍然提交，已保存的中文内容不会被清空。开启时 display: contents，不影响网格布局。
    <x-admin.zh><x-admin.input name="name_zh" label="中文名称" /></x-admin.zh>
--}}
@if (\App\Support\Locales::chineseEnabled())
    <div {{ $attributes->class('contents') }}>{{ $slot }}</div>
@else
    <div hidden {{ $attributes }}>{{ $slot }}</div>
@endif
