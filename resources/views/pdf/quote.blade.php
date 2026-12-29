{{--
    PDF 报价单（dompdf）。版式参照 bestarledscreen 的箱体报价单：页眉 Logo + 公司名 + 页码，
    公司信息、1. 产品说明、2. 参数表、3. 产品图片、4. 报价明细、条款和银行信息，页脚日期 + 标语，45° 水印。
    不加载远程资源；图片用本地文件路径（在 dompdf chroot 范围内）。
--}}
@use('App\Services\Quote\ScreenQuote')
@use('App\Support\Money')
@php
    $s = $screen->summary;
    $unit = $screen->unit();
    $storeName = $store->get('store_name') ?: config('app.name');
    $navy = '#000088';
    $money = fn (?int $cents) => $cents === null ? '' : number_format($cents / 100, 2, '.', ',');
    $len = fn ($mm) => ScreenQuote::length($mm, $unit);
    $sqm = fn (?float $a) => $a === null ? '' : ScreenQuote::trim(number_format($a, 2, '.', '')).' sqm';
    $items = $screen->items;
    // 连续的「含在箱体价格里」的行合并成一个单价单元格
    $spans = [];
    foreach ($items as $i => $item) {
        if ($item['price_mode'] === 'included') {
            $start = ($i > 0 && ($items[$i - 1]['price_mode'] ?? null) === 'included') ? $spans[$i - 1]['start'] : $i;
            $spans[$i] = ['start' => $start];
        }
    }
    $rowspan = [];
    foreach ($spans as $i => $span) {
        $rowspan[$span['start']] = ($rowspan[$span['start']] ?? 0) + 1;
    }
    $images = collect($s['images'] ?? [])
        ->map(fn ($path) => \Illuminate\Support\Facades\Storage::disk('public')->path($path))
        ->filter(fn ($path) => is_file($path))
        ->values();
    $logo = $store->get('quote_logo') ? \Illuminate\Support\Facades\Storage::disk('public')->path($store->get('quote_logo')) : null;
    $logo = $logo && is_file($logo) ? $logo : null;
    $title = ($s['product_name'] ?? 'LED display').' Solution';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $quote->number }} · {{ $title }}</title>
    <style>
        @page { margin: 78px 34px 46px 34px; }
        body { font-family: "DejaVu Serif Condensed", "DejaVu Serif", serif; font-size: 8pt; color: #000; }
        header { position: fixed; top: -62px; left: 0; right: 0; height: 40px; border-bottom: 0.6px solid #000; }
        header .logo { position: absolute; left: 0; top: 4px; height: 28px; }
        header .name { position: absolute; left: 175px; top: 9px; font-size: 14pt; color: {{ $navy }}; }
        footer { position: fixed; bottom: -32px; left: 0; right: 0; height: 18px; border-top: 0.6px solid #000; padding-top: 3px; font-size: 9pt; color: {{ $navy }}; }
        footer .date { position: absolute; left: 0; top: 3px; }
        footer .slogan { position: absolute; right: 0; top: 3px; }
        /* 页码「1/4」和 45° 水印在 QuotePdf 里用画布绘制 */
        h2 { font-size: 11pt; margin: 14px 0 6px; }
        table { width: 100%; border-collapse: collapse; }
        td, th { border: 0.6px solid #000; padding: 3px 5px; vertical-align: middle; }
        th { font-weight: bold; text-align: left; }
        .company td { text-align: center; }
        .company .strong { font-weight: bold; font-size: 9pt; }
        .num { text-align: right; white-space: nowrap; }
        .center { text-align: center; }
        .muted { color: #333; }
        .bold { font-weight: bold; }
        .pictures td { border: none; padding: 4px; width: 50%; text-align: center; }
        .pictures img { width: 260px; height: 220px; }
        .page-break { page-break-before: always; }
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
        <span class="date">{{ $quote->created_at->format('d-m-Y') }} · {{ $quote->number }}</span>
        @if ($store->get('quote_slogan'))
            <span class="slogan">{{ $store->get('quote_slogan') }}</span>
        @endif
    </footer>

    <table class="company">
        <tr><td class="strong">{{ $storeName }}</td></tr>
        @if ($store->get('address'))
            <tr><td>Address: {{ preg_replace('/\s*\R\s*/', ', ', (string) $store->get('address')) }}</td></tr>
        @endif
        <tr><td>
            @if ($store->get('phone')) ph: {{ $store->get('phone') }}&nbsp;&nbsp; @endif
            website: {{ preg_replace('#^https?://#', '', rtrim(config('app.url'), '/')) }}
        </td></tr>
        @if ($store->get('contact_email'))
            <tr><td>General contact email: {{ $store->get('contact_email') }}</td></tr>
        @endif
        <tr><td class="strong">{{ $title }}</td></tr>
    </table>

    <table style="margin-top: 6px">
        <tr>
            <td style="width: 50%"><span class="bold">Quotation No:</span> {{ $quote->number }}</td>
            <td><span class="bold">Date:</span> {{ $quote->created_at->format('d-m-Y') }}
                @if ($validUntil = $quote->validUntil()) &nbsp; <span class="bold">Valid until:</span> {{ $validUntil->format('d-m-Y') }} @endif
            </td>
        </tr>
        @if ($quote->isSubmitted())
            <tr>
                <td colspan="2">
                    <span class="bold">Prepared for:</span> {{ $quote->name }}@if ($quote->company), {{ $quote->company }}@endif
                    &nbsp;· {{ $quote->email }}@if ($quote->phone) · {{ $quote->phone }}@endif
                    @if ($quote->country) · {{ config('countries.'.$quote->country, $quote->country) }}@endif
                </td>
            </tr>
        @endif
    </table>

    <h2>1. Product Description</h2>
    <table>
        <tr><th style="width: 30px">No</th><th style="width: 120px">Item</th><th colspan="4">Description</th></tr>
        @php($n = 0)
        <tr><td>{{ ++$n }}</td><td>Product Name</td><td colspan="4">{{ $s['product_name'] }}</td></tr>
        @if ($s['model'])
            <tr><td>{{ ++$n }}</td><td>Model No</td><td colspan="4">{{ $s['model'] }}</td></tr>
        @endif
        <tr><td>{{ ++$n }}</td><td>Pixel Pitch</td><td colspan="4">{{ $s['pixel_pitch'] }}mm</td></tr>
        @if ($s['led_type'])
            <tr><td>{{ ++$n }}</td><td>Pixel Type</td><td colspan="4">{{ $s['led_type'] }}</td></tr>
        @endif
        @if ($s['module_width'])
            <tr><td>{{ ++$n }}</td><td>Module Size(mm)</td><td>Width</td><td>{{ $s['module_width'] }}</td><td>Height</td><td>{{ $s['module_height'] }}</td></tr>
        @endif
        <tr><td>{{ ++$n }}</td><td>Cabinet Size(mm)</td><td>Width</td><td>{{ $s['cabinet_width'] }}</td><td>Height</td><td>{{ $s['cabinet_height'] }}</td></tr>
        <tr><td>{{ ++$n }}</td><td>Cabinet Resolution(dots)</td><td>Width</td><td>{{ $s['cabinet_resolution_w'] }}</td><td>Height</td><td>{{ $s['cabinet_resolution_h'] }}</td></tr>
        @if ($s['required_width'])
            <tr><td>{{ ++$n }}</td><td>Required Display Size</td><td colspan="4">(W) {{ $len($s['required_width']) }} x (H) {{ $len($s['required_height']) }} = {{ $sqm($screen->requiredArea()) }}</td></tr>
        @endif
        <tr><td>{{ ++$n }}</td><td>Cabinet Quantity</td><td colspan="4">(W) {{ $s['columns'] }} x (H) {{ $s['rows'] }} = {{ $s['cabinets'] }} pcs</td></tr>
        <tr><td>{{ ++$n }}</td><td>Actual Display Area</td><td colspan="4">(W) {{ $len($s['actual_width']) }} x (H) {{ $len($s['actual_height']) }} = {{ $sqm($screen->actualArea()) }}</td></tr>
        <tr><td>{{ ++$n }}</td><td>Screen Resolution (dots)</td><td colspan="4">(W) {{ $s['resolution_w'] }} x (H) {{ $s['resolution_h'] }} = {{ $s['pixels'] }} dots</td></tr>
        @if ($s['weight'])
            <tr><td>{{ ++$n }}</td><td>Screen Weight</td><td colspan="4">about {{ ScreenQuote::trim(number_format($s['weight'], 2, '.', '')) }} kg</td></tr>
        @endif
        @if ($s['max_power'])
            <tr><td>{{ ++$n }}</td><td>Max / Average Power</td><td colspan="4">{{ $s['max_power'] }} / {{ $s['avg_power'] ?? '-' }} W</td></tr>
        @endif
    </table>

    @if (! empty($s['spec_rows']))
        <h2>2. Parameter Description</h2>
        <table>
            <tr><th colspan="3" class="center">{{ $s['product_name'] }} specifications</th></tr>
            @foreach ($s['spec_rows'] as $i => $row)
                <tr><td style="width: 30px">{{ $i + 1 }}</td><td style="width: 170px">{{ $row['label'] }}</td><td>{{ $row['value'] }}</td></tr>
            @endforeach
            @if ($s['spec_note'])
                <tr><td colspan="3"><span class="bold">Note:</span> {{ $s['spec_note'] }}</td></tr>
            @endif
        </table>
    @endif

    @if ($images->isNotEmpty())
        <div class="page-break"></div>
        <h2>3. Product Pictures</h2>
        <table class="pictures">
            @foreach ($images->chunk(2) as $pair)
                <tr>
                    @foreach ($pair as $path)
                        <td><img src="{{ $path }}" alt=""></td>
                    @endforeach
                    @if ($pair->count() === 1)
                        <td></td>
                    @endif
                </tr>
            @endforeach
        </table>
    @endif

    <div class="page-break"></div>
    <h2>{{ $images->isNotEmpty() ? '4' : '3' }}. Quotation</h2>
    <table>
        <tr>
            <th style="width: 26px">NO</th><th>Item</th><th style="width: 34px">Unit</th><th style="width: 48px" class="num">Quantity</th>
            <th style="width: 110px" class="num">Unit Price ({{ $screen->currency }})</th><th style="width: 70px" class="num">Amount ({{ $screen->currency }})</th>
        </tr>
        @foreach ($items as $i => $item)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>
                    {{ $item['name'] }}
                    @if ($item['note']) <div class="muted">{{ $item['note'] }}</div> @endif
                </td>
                <td>{{ $item['quantity'] !== null ? $item['unit'] : '' }}</td>
                <td class="num">{{ $item['quantity'] !== null ? $item['quantity'] : 'optional' }}</td>
                @if ($item['price_mode'] === 'included')
                    @if (isset($rowspan[$i]))
                        <td rowspan="{{ $rowspan[$i] }}" class="center">included in display price</td>
                    @endif
                @elseif ($item['price_mode'] === 'optional')
                    <td></td>
                @else
                    <td class="num">{{ $money($item['unit_price']) }}</td>
                @endif
                <td class="num">{{ $money($item['amount']) }}</td>
            </tr>
        @endforeach
        <tr>
            <td>{{ count($items) + 1 }}</td>
            <td colspan="4" class="bold">Total cost for required led display</td>
            <td class="num bold">{{ $money($screen->total) }}</td>
        </tr>
        @if ($store->get('quote_warranty'))
            <tr><td>{{ count($items) + 2 }}</td><td colspan="4">Warranty</td><td class="num">{{ $store->get('quote_warranty') }}</td></tr>
        @endif
    </table>

    @php($bank = $store->bankInfo())
    @if ($store->get('quote_price_term') || $store->get('quote_payment_term') || $bank || $store->get('quote_lead_time') || $store->get('quote_warranty'))
        <table style="margin-top: 10px" class="keep">
            <tr><td colspan="2" class="bold">Notes:</td></tr>
            @php($k = 0)
            @if ($store->get('quote_price_term'))
                <tr><td colspan="2">{{ ++$k }}.Price term: {{ $store->get('quote_price_term') }}</td></tr>
            @endif
            @if ($store->get('quote_payment_term'))
                <tr><td colspan="2">{{ ++$k }}.Payment term: {{ $store->get('quote_payment_term') }}</td></tr>
            @endif
            @if ($bank)
                <tr><td colspan="2" class="bold">BANK INFORMATION:</td></tr>
                @foreach ($bank as $row)
                    <tr><td style="width: 130px">{{ $row['label'] }}</td><td>{{ $row['value'] }}</td></tr>
                @endforeach
            @endif
            @if ($store->get('quote_lead_time'))
                <tr><td colspan="2">{{ ++$k }}.Lead time: {{ $store->get('quote_lead_time') }}</td></tr>
            @endif
            @if ($store->get('quote_warranty'))
                <tr><td colspan="2">{{ ++$k }}.Warranty: {{ $store->get('quote_warranty') }}</td></tr>
            @endif
        </table>
    @endif
</body>
</html>
