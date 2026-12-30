@props(['sort', 'options'])

<form method="get" class="flex items-center gap-2 text-sm">
    @foreach (request()->except(['sort', 'page']) as $key => $value)
        @if (is_string($value))
            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
        @elseif (is_array($value))
            {{-- Filters such as pitch[]=2.6 and attr[12][]=Novastar --}}
            @foreach ($value as $subKey => $item)
                @if (is_string($item))
                    <input type="hidden" name="{{ $key }}[]" value="{{ $item }}">
                @elseif (is_array($item) && is_numeric($subKey))
                    @foreach ($item as $subItem)
                        @if (is_string($subItem))
                            <input type="hidden" name="{{ $key }}[{{ $subKey }}][]" value="{{ $subItem }}">
                        @endif
                    @endforeach
                @endif
            @endforeach
        @endif
    @endforeach

    <label for="sort" class="text-xs font-medium text-slate-500">{{ __('Sort by') }}</label>
    <select id="sort" name="sort" onchange="this.form.submit()" class="rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 shadow-sm focus:border-sky-500 focus:outline-none">
        @foreach ($options as $value => $label)
            <option value="{{ $value }}" @selected($value === $sort)>{{ __($label) }}</option>
        @endforeach
    </select>
    <noscript><button type="submit" class="rounded-lg border px-2 py-1">{{ __('Apply') }}</button></noscript>
</form>
