{{-- Quotation result: screen summary and bill of materials. Used by the live preview and the saved quotation page. --}}
@use('App\Services\Quote\ScreenQuote')
@use('App\Support\Money')
@php
    $preview ??= false;
    $s = $screen->summary;
    $unit = $screen->unit();
    $other = $unit === 'm' ? 'ft' : 'm';
    $dimensions = fn ($w, $h, $u) => ScreenQuote::length($w, $u).' × '.ScreenQuote::length($h, $u);
    $sqm = fn (?float $area) => $area === null ? '–' : ScreenQuote::trim(number_format($area, 2, '.', '')).' sqm';
@endphp

<div class="space-y-6">
    <dl class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        @if ($s['required_width'])
            <div class="rounded-xl bg-slate-50 p-4">
                <dt class="text-[11px] font-bold uppercase tracking-wider text-slate-500">{{ __('Required display size') }}</dt>
                <dd class="mt-1 font-semibold text-slate-900">{{ $dimensions($s['required_width'], $s['required_height'], $unit) }} = {{ $sqm($screen->requiredArea()) }}</dd>
            </div>
        @endif
        <div class="rounded-xl bg-sky-50 p-4">
            <dt class="text-[11px] font-bold uppercase tracking-wider text-sky-700">{{ __('Cabinet quantity') }}</dt>
            <dd class="mt-1 font-semibold text-slate-900" data-testid="cabinets">(W) {{ $s['columns'] }} × (H) {{ $s['rows'] }} = {{ number_format($s['cabinets']) }} pcs</dd>
        </div>
        <div class="rounded-xl bg-slate-50 p-4">
            <dt class="text-[11px] font-bold uppercase tracking-wider text-slate-500">{{ __('Actual display size') }}</dt>
            <dd class="mt-1 font-semibold text-slate-900">{{ $dimensions($s['actual_width'], $s['actual_height'], $unit) }} = {{ $sqm($screen->actualArea()) }}</dd>
            <dd class="text-xs text-slate-500">{{ $dimensions($s['actual_width'], $s['actual_height'], $other) }}</dd>
        </div>
        <div class="rounded-xl bg-slate-50 p-4">
            <dt class="text-[11px] font-bold uppercase tracking-wider text-slate-500">{{ __('Screen resolution') }}</dt>
            <dd class="mt-1 font-semibold text-slate-900">{{ number_format($s['resolution_w']) }} × {{ number_format($s['resolution_h']) }} = {{ number_format($s['pixels']) }} dots</dd>
        </div>
        <div class="rounded-xl bg-slate-50 p-4">
            <dt class="text-[11px] font-bold uppercase tracking-wider text-slate-500">{{ __('Cabinet') }}</dt>
            <dd class="mt-1 font-semibold text-slate-900">P{{ $s['pixel_pitch'] }} · {{ $s['cabinet_width'] }} × {{ $s['cabinet_height'] }} mm</dd>
            <dd class="text-xs text-slate-500">{{ $s['cabinet_resolution_w'] }} × {{ $s['cabinet_resolution_h'] }} dots per cabinet</dd>
        </div>
        @if ($s['weight'] || $s['max_power'])
            <div class="rounded-xl bg-slate-50 p-4">
                <dt class="text-[11px] font-bold uppercase tracking-wider text-slate-500">{{ __('Weight / power') }}</dt>
                <dd class="mt-1 font-semibold text-slate-900">
                    {{ $s['weight'] ? 'about '.ScreenQuote::trim(number_format($s['weight'], 2, '.', '')).' kg' : '–' }}
                </dd>
                @if ($s['max_power'])
                    <dd class="text-xs text-slate-500">{{ __('Max / average power') }}: {{ number_format($s['max_power']) }} / {{ number_format($s['avg_power'] ?? 0) }} W</dd>
                @endif
            </div>
        @endif
    </dl>

    <div class="overflow-x-auto rounded-xl border border-slate-200">
        <table class="w-full min-w-[640px] text-sm">
            <thead class="bg-slate-50 text-left text-[11px] font-bold uppercase tracking-wider text-slate-500">
                <tr>
                    <th scope="col" class="px-3 py-2.5">No</th>
                    <th scope="col" class="px-3 py-2.5">{{ __('Item') }}</th>
                    <th scope="col" class="px-3 py-2.5">{{ __('Unit') }}</th>
                    <th scope="col" class="px-3 py-2.5 text-right">{{ __('Quantity') }}</th>
                    <th scope="col" class="px-3 py-2.5 text-right">{{ __('Unit price') }} ({{ $screen->currency }})</th>
                    <th scope="col" class="px-3 py-2.5 text-right">{{ __('Amount') }} ({{ $screen->currency }})</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($screen->items as $index => $item)
                    <tr class="align-top">
                        <td class="px-3 py-2.5 text-slate-400">{{ $index + 1 }}</td>
                        <td class="px-3 py-2.5">
                            <span class="font-semibold text-slate-900">{{ $item['name'] }}</span>
                            @if ($item['rule'] && $item['price_mode'] !== 'optional')
                                <span class="block text-xs text-slate-500">{{ $item['rule'] }}</span>
                            @endif
                            @if ($item['note'])
                                <span class="block text-xs text-slate-500">{{ $item['note'] }}</span>
                            @endif
                        </td>
                        <td class="px-3 py-2.5 text-slate-600">{{ $item['quantity'] !== null ? $item['unit'] : '' }}</td>
                        <td class="px-3 py-2.5 text-right font-mono text-slate-900">{{ $item['quantity'] !== null ? number_format($item['quantity']) : __('optional') }}</td>
                        <td class="px-3 py-2.5 text-right">
                            @if ($item['price_mode'] === 'included')
                                <span class="text-xs font-semibold text-emerald-700">{{ __('included in display price') }}</span>
                            @elseif ($item['price_mode'] === 'optional')
                                <span class="text-xs text-slate-400">–</span>
                            @else
                                <span class="font-mono">{{ Money::format((int) $item['unit_price']) }}</span>
                            @endif
                        </td>
                        <td class="px-3 py-2.5 text-right font-mono font-semibold text-slate-900">{{ Money::format((int) $item['amount']) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot class="border-t-2 border-slate-200 bg-slate-50">
                <tr>
                    <th scope="row" colspan="5" class="px-3 py-3 text-right text-sm font-bold text-slate-700">{{ __('Total') }}</th>
                    <td class="px-3 py-3 text-right font-mono text-lg font-extrabold text-slate-900" data-testid="total">{{ Money::format($screen->total) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>

    @if ($approx = app(\App\Support\Currencies::class)->approximate($screen->total))
        <p class="text-right text-xs text-slate-500">{{ $approx }} · {{ __('Approximate. You pay in :currency.', ['currency' => $screen->currency]) }}</p>
    @endif
    @if ($preview)
        <p class="text-xs text-slate-500">{{ __('Shipping and tax are calculated at checkout or confirmed by our sales team.') }}</p>
    @endif
</div>
