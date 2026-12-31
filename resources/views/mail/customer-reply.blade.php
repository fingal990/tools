{{-- 业务员写的纯文本正文：每段放进 <p>，段内换行变成 <br>，不当 Markdown 解析（客户看到的就是业务员写的）。纯文本版本见 customer-reply-text。 --}}
<x-mail::message>
@foreach ($paragraphs as $paragraph)
<p>{!! nl2br(e($paragraph), false) !!}</p>

@endforeach
<p><strong>{{ $salesperson->name }}</strong><br>
{{ $storeName }}<br>
Email: <a href="mailto:{{ $salesperson->email }}">{{ $salesperson->email }}</a>
@if ($phone)
<br>Phone: {{ $phone }}
@endif
@if ($whatsapp)
<br>WhatsApp: {{ $whatsapp }}
@endif
@if ($website)
<br><a href="{{ $website }}">{{ $websiteLabel }}</a>
@endif
</p>
</x-mail::message>
