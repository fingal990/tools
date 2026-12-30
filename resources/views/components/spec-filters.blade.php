{{-- LED parameter filters (pixel pitch, encapsulation, indoor/outdoor, filterable template parameters) for category and search pages. --}}
@props(['options', 'filters'])
@php
    $groups = [
        'pitch' => __('Pixel pitch'),
        'environment' => __('Application'),
        'encapsulation' => __('Encapsulation'),
    ];
    $active = collect($filters)->flatten()->isNotEmpty();
    $hasOptions = collect($options)->contains(fn ($values) => count($values) > 0);
    $chip = 'inline-block rounded-lg border border-slate-200 bg-slate-50 px-3 py-1 text-xs font-semibold text-slate-700 transition peer-checked:border-sky-500 peer-checked:bg-sky-50 peer-checked:text-sky-700 peer-focus-visible:ring-2 peer-focus-visible:ring-sky-400 hover:border-sky-300';
@endphp
@if ($hasOptions || $active)
    <form method="get" {{ $attributes->class('rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm') }} aria-label="{{ __('Filter products') }}">
        @foreach (request()->except(['pitch', 'encapsulation', 'environment', 'attr', 'page']) as $key => $value)
            @if (is_string($value))
                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
            @endif
        @endforeach
        <div class="flex flex-wrap items-start gap-x-8 gap-y-4">
            @foreach ($groups as $key => $label)
                @if (count($options[$key] ?? []) > 0)
                    <fieldset>
                        <legend class="mb-2 text-[11px] font-bold uppercase tracking-wider text-slate-500">{{ $label }}</legend>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach ($options[$key] as $value => $text)
                                <label class="cursor-pointer">
                                    <input type="checkbox" name="{{ $key }}[]" value="{{ $value }}" class="peer sr-only" onchange="this.form.submit()" @checked(in_array((string) $value, $filters[$key] ?? [], true))>
                                    <span class="{{ $chip }}">{{ $text }}</span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                @endif
            @endforeach
            @foreach ($options['attr'] ?? [] as $fieldId => $group)
                <fieldset>
                    <legend class="mb-2 text-[11px] font-bold uppercase tracking-wider text-slate-500">{{ $group['label'] }}</legend>
                    <div class="flex flex-wrap gap-1.5">
                        @foreach ($group['options'] as $value => $text)
                            <label class="cursor-pointer">
                                <input type="checkbox" name="attr[{{ $fieldId }}][]" value="{{ $value }}" class="peer sr-only" onchange="this.form.submit()" @checked(in_array((string) $value, $filters['attr'][$fieldId] ?? [], true))>
                                <span class="{{ $chip }}">{{ $text }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            @endforeach
            <div class="ml-auto flex items-center gap-3 self-end">
                <noscript><button type="submit" class="rounded-lg border border-slate-300 px-3 py-1 text-xs font-semibold">{{ __('Apply') }}</button></noscript>
                @if ($active)
                    <a href="{{ url()->current().(request()->filled('q') ? '?'.http_build_query(['q' => request('q')]) : '') }}" class="text-xs font-semibold text-sky-600 hover:underline">{{ __('Clear filters') }}</a>
                @endif
            </div>
        </div>
    </form>
@endif
