@if ($paginator->hasPages())
    <nav class="flex flex-wrap items-center justify-between gap-3 text-xs" aria-label="分页">
        <span class="text-slate-400">共 {{ $paginator->total() }} 条，第 {{ $paginator->currentPage() }} / {{ $paginator->lastPage() }} 页</span>
        <div class="flex items-center gap-1">
            @if ($paginator->onFirstPage())
                <span class="rounded-lg px-2.5 py-1.5 text-slate-300"><x-admin.icon name="left" class="h-3.5 w-3.5" stroke="2" /></span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="rounded-lg px-2.5 py-1.5 text-slate-500 hover:bg-slate-100" aria-label="上一页"><x-admin.icon name="left" class="h-3.5 w-3.5" stroke="2" /></a>
            @endif

            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="px-2 text-slate-400">{{ $element }}</span>
                @endif
                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <span aria-current="page" class="min-w-[30px] rounded-lg bg-slate-900 px-2.5 py-1.5 text-center font-bold text-white">{{ $page }}</span>
                        @else
                            <a href="{{ $url }}" class="min-w-[30px] rounded-lg px-2.5 py-1.5 text-center font-semibold text-slate-600 hover:bg-slate-100">{{ $page }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="rounded-lg px-2.5 py-1.5 text-slate-500 hover:bg-slate-100" aria-label="下一页"><x-admin.icon name="right" class="h-3.5 w-3.5" stroke="2" /></a>
            @else
                <span class="rounded-lg px-2.5 py-1.5 text-slate-300"><x-admin.icon name="right" class="h-3.5 w-3.5" stroke="2" /></span>
            @endif
        </div>
    </nav>
@endif
