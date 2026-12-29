{{-- 防垃圾字段：打开表单时的加密时间戳，以及真人看不到、机器人会填的陷阱字段（见 ContactRequest::looksAutomated()）。 --}}
@php($trapId = 'trap-'.\Illuminate\Support\Str::random(6))
<input type="hidden" name="_t" value="{{ \App\Http\Requests\ContactRequest::timestamp() }}">
<div class="absolute -left-[9999px] h-px w-px overflow-hidden" aria-hidden="true">
    <label for="{{ $trapId }}">{{ __('Leave this field empty') }}</label>
    <input id="{{ $trapId }}" type="text" name="website" tabindex="-1" autocomplete="off">
</div>
