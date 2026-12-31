{{--
    询盘和报价单详情页的「跟进记录」时间线，最新的在前。<x-admin.follow-up-timeline :notes="$quote->notes" />
    notes：InquiryNote / QuoteNote 列表（预加载 admin）。文字和操作人来自 FollowUp::describe() / actor()。
--}}
@use('App\Models\FollowUpNote')
@use('App\Services\Sales\FollowUp')
@props(['notes'])
@php
    $icons = [FollowUpNote::TYPE_NOTE => 'chat', FollowUpNote::TYPE_STATUS => 'refresh', FollowUpNote::TYPE_ASSIGN => 'user', FollowUpNote::TYPE_AUTO_ASSIGN => 'bolt'];
@endphp
@if ($notes->isEmpty())
    <p class="rounded-xl border border-dashed border-slate-200 px-4 py-6 text-center text-[13px] text-slate-400">还没有跟进记录。</p>
@else
    <ol class="relative space-y-4 border-l border-slate-200 pl-6">
        @foreach ($notes as $note)
            <li class="relative">
                <span class="absolute top-0.5 -left-[2.05rem] flex h-6 w-6 items-center justify-center rounded-full bg-white ring-1 ring-slate-200">
                    <x-admin.icon :name="$icons[$note->type] ?? 'chat'" class="h-3.5 w-3.5 text-slate-500" />
                </span>
                <p class="text-[11px] text-slate-400">
                    <span class="font-bold text-slate-600">{{ FollowUp::actor($note) }}</span>
                    · <span title="{{ $note->created_at?->format('Y-m-d H:i:s') }}">{{ $note->created_at?->format('Y-m-d H:i') }}</span>
                </p>
                <p @class(['mt-1 text-[13px] break-words whitespace-pre-line', 'text-slate-800' => $note->type === FollowUpNote::TYPE_NOTE, 'font-semibold text-slate-600' => $note->type !== FollowUpNote::TYPE_NOTE])>{{ FollowUp::describe($note) }}</p>
            </li>
        @endforeach
    </ol>
@endif
