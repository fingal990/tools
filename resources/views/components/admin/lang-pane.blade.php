{{--
    x-admin.form-section（带 langs）里一种语言的字段。lang：en 或 zh；其他属性（class 等）加在外层 div 上。
    <x-admin.lang-pane lang="zh" class="space-y-5"> <x-admin.textarea name="description_zh" … /> </x-admin.lang-pane>
    前台开启中文时，卡片右上角的「English | 中文」决定显示哪一块（admin.css 按卡片的 data-lang-tab 隐藏另一块）。
    没开启中文时只显示英文，中文这一块隐藏，但里面的输入框照样提交，已保存的中文不会被清空（同 x-admin.zh）。
    里面有服务器返回的错误（x-admin.field / x-admin.switch 输出的有文字的 .adm-error）时加 data-has-errors，
    x-admin.form-section 据此默认打开这块并在切换按钮上标红点。
--}}
@props(['lang'])
@php
    if (! in_array($lang, ['en', 'zh'], true)) {
        throw new InvalidArgumentException("x-admin.lang-pane: lang 只能是 en 或 zh，收到 {$lang}");
    }
    $hasErrors = preg_match('/class="adm-error[^"]*"(?:\s+id="[^"]*")?\s*>\s*[^<\s]/', (string) $slot) === 1;
    $hidden = $lang === 'zh' && ! \App\Support\Locales::chineseEnabled();
@endphp
<div data-lang-pane="{{ $lang }}" @if ($hasErrors) data-has-errors @endif @if ($hidden) hidden @endif {{ $attributes }}>
    {{ $slot }}
</div>
