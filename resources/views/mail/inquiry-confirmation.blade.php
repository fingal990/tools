<x-mail::message>
# Thank you, {{ $contactMessage->name }}!

We have received your {{ $contactMessage->source === \App\Models\ContactMessage::SOURCE_CONTACT ? 'message' : 'inquiry' }} and will reply within one business day. Here is a copy for your records.

@if ($contactMessage->product)
**Product** [{{ $contactMessage->product->name }}]({{ route('products.show', $contactMessage->product) }})

@endif
@foreach (['quantity' => 'Quantity', 'screen_size' => 'Screen size', 'application' => 'Application', 'expected_lead_time' => 'Expected delivery', 'company' => 'Company', 'phone' => 'WhatsApp / phone'] as $field => $label)
@if (filled($contactMessage->{$field}))
**{{ $label }}** {{ $contactMessage->{$field} }}

@endif
@endforeach
@if ($contactMessage->country)
**Country / region** {{ config('countries.'.$contactMessage->country, $contactMessage->country) }}

@endif
@if ($contactMessage->order_number)
**Order number** {{ $contactMessage->order_number }}

@endif
<x-mail::panel>
{!! nl2br(e($contactMessage->message)) !!}
</x-mail::panel>

@if ($contactMessage->attachments->isNotEmpty())
**Attached files** {{ $contactMessage->attachments->pluck('original_name')->implode(', ') }}

@endif
If you have more details, simply reply to this email.

@if ($contactEmail)
Email: {{ $contactEmail }}<br>
@endif
@if ($phone)
Phone: {{ $phone }}<br>
@endif
@if ($whatsapp)
WhatsApp: {{ $whatsapp }}<br>
@endif

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
