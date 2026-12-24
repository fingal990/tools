@props(['sort', 'options'])

<form method="get" class="flex items-center gap-2 text-sm">
    @foreach (request()->except(['sort', 'page']) as $key => $value)
        @if (is_string($value))
            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
        @endif
    @endforeach

    <label for="sort">Sort by</label>
    <select id="sort" name="sort" onchange="this.form.submit()" class="rounded-md border border-gray-300 px-2 py-1">
        @foreach ($options as $value => $label)
            <option value="{{ $value }}" @selected($value === $sort)>{{ $label }}</option>
        @endforeach
    </select>
    <noscript><button type="submit" class="rounded-md border px-2 py-1">Apply</button></noscript>
</form>
