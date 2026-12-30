@props(['network'])

{{-- Small monochrome social network glyphs for the footer (店铺设置 → 页脚设置 → 社交媒体). --}}
<svg {{ $attributes->merge(['viewBox' => '0 0 24 24', 'aria-hidden' => 'true']) }}>
    @switch($network)
        @case('facebook')
            <path fill="currentColor" d="M14 8h3V4h-3a4 4 0 0 0-4 4v2H8v4h2v6h4v-6h3l1-4h-4V8.5a.5.5 0 0 1 .5-.5Z"/>
            @break
        @case('linkedin')
            <path fill="currentColor" d="M4 9h3v11H4zM5.5 3.5a1.75 1.75 0 1 1 0 3.5 1.75 1.75 0 0 1 0-3.5ZM10 9h3v1.6c.5-.9 1.7-1.85 3.5-1.85 3.1 0 3.5 2.05 3.5 4.65V20h-3v-5.8c0-1.4 0-3.1-1.9-3.1s-2.1 1.5-2.1 3V20h-3z"/>
            @break
        @case('youtube')
            <path fill="currentColor" fill-rule="evenodd" d="M21.6 7.2a2.5 2.5 0 0 0-1.8-1.8C18.2 5 12 5 12 5s-6.2 0-7.8.4A2.5 2.5 0 0 0 2.4 7.2 26 26 0 0 0 2 12a26 26 0 0 0 .4 4.8 2.5 2.5 0 0 0 1.8 1.8C5.8 19 12 19 12 19s6.2 0 7.8-.4a2.5 2.5 0 0 0 1.8-1.8A26 26 0 0 0 22 12a26 26 0 0 0-.4-4.8ZM10 15V9l5.2 3Z"/>
            @break
        @case('instagram')
            <g fill="none" stroke="currentColor" stroke-width="2">
                <rect x="3.5" y="3.5" width="17" height="17" rx="5"/>
                <circle cx="12" cy="12" r="4"/>
            </g>
            <circle cx="17.2" cy="6.8" r="1.2" fill="currentColor"/>
            @break
        @case('tiktok')
            <path fill="currentColor" d="M16.5 3c.3 2.2 1.7 3.7 4 4v3c-1.5 0-2.9-.4-4-1.2V15a6 6 0 1 1-6-6h.5v3.1a3 3 0 1 0 2.5 2.9V3z"/>
            @break
        @case('x')
            <path fill="currentColor" d="M4 4h4.6L20 20h-4.6z"/>
            <path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" d="M19.2 4.8 13.4 11.2M10.6 12.8l-5.8 6.4"/>
            @break
        @default
            <circle cx="12" cy="12" r="8" fill="none" stroke="currentColor" stroke-width="2"/>
    @endswitch
</svg>
