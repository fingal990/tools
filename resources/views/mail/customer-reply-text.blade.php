{{-- CustomerReply 的纯文本版本：正文原样，后面是签名。纯文本邮件不转义。 --}}
{!! trim($body) !!}

{!! $salesperson->name !!}
{!! $storeName !!}
Email: {!! $salesperson->email !!}
@if ($phone)
Phone: {!! $phone !!}
@endif
@if ($whatsapp)
WhatsApp: {!! $whatsapp !!}
@endif
@if ($website)
{!! $website !!}
@endif
