{{--
    形式发票（PI，dompdf），英文。版式照报价单 PDF（pdf/quote.blade.php）：页眉 Logo + 店铺名 + 页码，卖方信息，
    PI 编号和日期，买方和收货地址，明细、金额、订金和尾款，条款和银行信息，页脚日期 + 标语，45° 水印（PdfDecorations）。
    页码「1/2」和水印在 PdfDecorations 里用画布绘制。不加载远程资源；Logo 用本地文件路径。
--}}
@use('App\Models\Address')
@php
    $storeName = $store->get('store_name') ?: config('app.name');
    $seller = $store->get('company_legal_name') ?: $storeName;
    $navy = '#000088';
    $money = fn (?int $cents) => number_format(($cents ?? 0) / 100, 2, '.', ',');
    $currency = $order->currency;
    $logo = $store->get('quote_logo') ? \Illuminate\Support\Facades\Storage::disk('public')->path($store->get('quote_logo')) : null;
    $logo = $logo && is_file($logo) ? $logo : null;
    $address = new Address($order->shipping_address ?? []);
    $buyer = $order->user?->name ?: $address->fullName();
    $taxRate = $order->tax_rate !== null ? rtrim(rtrim((string) $order->tax_rate, '0'), '.') : null;
    $bank = $store->bankInfo();
    $notes = array_values(array_filter([
        $store->get('quote_price_term') ? 'Price term: '.$store->get('quote_price_term') : null,
        $paymentTerm ? 'Payment term: '.$paymentTerm : null,
        $store->get('quote_lead_time') ? 'Lead time: '.$store->get('quote_lead_time') : null,
        $store->get('quote_warranty') ? 'Warranty: '.$store->get('quote_warranty') : null,
    ]));
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $number }} · Proforma Invoice</title>
    <style>
        @page { margin: 78px 34px 46px 34px; }
        body { font-family: "DejaVu Serif Condensed", "DejaVu Serif", serif; font-size: 8pt; color: #000; }
        header { position: fixed; top: -62px; left: 0; right: 0; height: 40px; border-bottom: 0.6px solid #000; }
        header .logo { position: absolute; left: 0; top: 4px; height: 28px; }
        header .name { position: absolute; left: 175px; top: 9px; font-size: 14pt; color: {{ $navy }}; }
        footer { position: fixed; bottom: -32px; left: 0; right: 0; height: 18px; border-top: 0.6px solid #000; padding-top: 3px; font-size: 9pt; color: {{ $navy }}; }
        footer .date { position: absolute; left: 0; top: 3px; }
        footer .slogan { position: absolute; right: 0; top: 3px; }
        h2 { font-size: 11pt; margin: 14px 0 6px; }
        table { width: 100%; border-collapse: collapse; }
        td, th { border: 0.6px solid #000; padding: 3px 5px; vertical-align: top; }
        th { font-weight: bold; text-align: left; }
        .company td { text-align: center; }
        .company .strong { font-weight: bold; font-size: 9pt; }
        .company .title { font-weight: bold; font-size: 12pt; letter-spacing: 1px; color: {{ $navy }}; }
        .num { text-align: right; white-space: nowrap; }
        .muted { color: #333; }
        .bold { font-weight: bold; }
        .label { font-weight: bold; width: 80px; }
        .keep { page-break-inside: avoid; }
    </style>
</head>
<body>
    <header>
        @if ($logo)
            <img class="logo" src="{{ $logo }}" alt="">
        @endif
        <div class="name" @if (! $logo) style="left: 0" @endif>{{ $storeName }}</div>
    </header>
    <footer>
        <span class="date">{{ $issuedAt->format('d-m-Y') }} · {{ $number }}</span>
        @if ($store->get('quote_slogan'))
            <span class="slogan">{{ $store->get('quote_slogan') }}</span>
        @endif
    </footer>

    <table class="company">
        <tr><td class="strong">{{ $seller }}</td></tr>
        @if ($store->get('company_tax_id'))
            <tr><td>VAT / Tax ID: {{ $store->get('company_tax_id') }}</td></tr>
        @endif
        @if ($store->get('address'))
            <tr><td>Address: {{ preg_replace('/\s*\R\s*/', ', ', (string) $store->get('address')) }}</td></tr>
        @endif
        <tr><td>
            @if ($store->get('phone')) ph: {{ $store->get('phone') }}&nbsp;&nbsp; @endif
            website: {{ preg_replace('#^https?://#', '', rtrim(config('app.url'), '/')) }}
        </td></tr>
        @if ($store->get('contact_email'))
            <tr><td>Email: {{ $store->get('contact_email') }}</td></tr>
        @endif
        <tr><td class="title">PROFORMA INVOICE</td></tr>
    </table>

    <table style="margin-top: 6px">
        <tr>
            <td style="width: 50%"><span class="bold">PI No:</span> {{ $number }}</td>
            <td><span class="bold">Date:</span> {{ $issuedAt->format('d-m-Y') }}
                @if ($validUntil) &nbsp; <span class="bold">Valid until:</span> {{ $validUntil->format('d-m-Y') }} @endif
            </td>
        </tr>
        <tr>
            <td><span class="bold">Order No:</span> {{ $order->number }}</td>
            <td><span class="bold">Order date:</span> {{ $order->created_at->format('d-m-Y') }}</td>
        </tr>
    </table>

    <table style="margin-top: 6px" class="keep">
        <tr><th style="width: 50%">Buyer</th><th>Ship to</th></tr>
        <tr>
            <td>
                @if ($buyer) <div class="bold">{{ $buyer }}</div> @endif
                @if ($address->company) <div>{{ $address->company }}</div> @endif
                <div>{{ $order->email }}</div>
                @if ($address->phone) <div>{{ $address->phone }}</div> @endif
            </td>
            <td>
                @forelse ($order->shippingAddressLines() as $line)
                    <div>{{ $line }}</div>
                @empty
                    <div class="muted">To be confirmed</div>
                @endforelse
            </td>
        </tr>
    </table>

    <h2>Items</h2>
    <table>
        <tr>
            <th style="width: 26px">No</th><th>Item</th><th style="width: 135px">SKU</th>
            <th style="width: 90px" class="num">Unit Price ({{ $currency }})</th><th style="width: 40px" class="num">Qty</th>
            <th style="width: 80px" class="num">Amount ({{ $currency }})</th>
        </tr>
        @foreach ($order->items as $i => $item)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>
                    {{ $item->name }}@if ($item->variant_name) · {{ $item->variant_name }}@endif
                    @if ($item->note) <div class="muted">{{ $item->note }}</div> @endif
                </td>
                <td>{{ $item->sku }}</td>
                <td class="num">{{ $money($item->unit_price) }}</td>
                <td class="num">{{ $item->quantity }}</td>
                <td class="num">{{ $money($item->line_total) }}</td>
            </tr>
        @endforeach
        <tr><td colspan="5" class="num">Subtotal</td><td class="num">{{ $money($order->subtotal) }}</td></tr>
        @if ($order->discount_total > 0)
            <tr><td colspan="5" class="num">Discount @if ($order->coupon_code) ({{ $order->coupon_code }}) @endif</td><td class="num">-{{ $money($order->discount_total) }}</td></tr>
        @endif
        @if ($order->shipping_total > 0 || $order->shipping_method_name)
            <tr><td colspan="5" class="num">Shipping @if ($order->shipping_method_name) ({{ $order->shipping_method_name }}) @endif</td><td class="num">{{ $money($order->shipping_total) }}</td></tr>
        @endif
        @if ($order->tax_total > 0)
            <tr><td colspan="5" class="num">Tax @if ($order->tax_name) ({{ $order->tax_name }}@if ($taxRate) {{ $taxRate }}%@endif) @endif</td><td class="num">{{ $money($order->tax_total) }}</td></tr>
        @endif
        <tr><td colspan="5" class="num bold">Total ({{ $currency }})</td><td class="num bold">{{ $money($order->total) }}</td></tr>
        @if ($depositPercent !== null)
            <tr><td colspan="5" class="num">Deposit ({{ $depositPercent }}%)</td><td class="num">{{ $money($order->deposit_amount) }}</td></tr>
            <tr><td colspan="5" class="num">Balance, before shipment</td><td class="num">{{ $money($order->total - $order->deposit_amount) }}</td></tr>
        @endif
        <tr><td colspan="5" class="num">Amount received</td><td class="num">{{ $money($order->amount_paid) }}</td></tr>
        <tr><td colspan="5" class="num bold">Balance due</td><td class="num bold">{{ $money($order->balanceDue()) }}</td></tr>
    </table>

    @if ($notes !== [] || $bank)
        <table style="margin-top: 10px" class="keep">
            <tr><td colspan="2" class="bold">Notes:</td></tr>
            @foreach ($notes as $k => $note)
                <tr><td colspan="2">{{ $k + 1 }}.{{ $note }}</td></tr>
            @endforeach
            @if ($bank)
                <tr><td colspan="2" class="bold">BANK INFORMATION:</td></tr>
                @foreach ($bank as $row)
                    <tr><td style="width: 130px">{{ $row['label'] }}</td><td>{{ $row['value'] }}</td></tr>
                @endforeach
                <tr><td colspan="2">Please write order #{{ $order->number }} in the transfer reference.</td></tr>
            @endif
        </table>
    @endif
</body>
</html>
