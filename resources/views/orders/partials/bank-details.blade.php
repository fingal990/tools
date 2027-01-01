{{-- The shop's bank account (店铺设置 → 报价单 → 银行信息) and the bank transfer instructions (设置 → 支付方式). --}}
@php($bankTransfer = app(\App\Payments\BankTransferGateway::class))
@if (($bankDetails = $bankTransfer->bankDetails()) !== [])
    <h3 class="mt-5 text-sm font-semibold text-gray-900">Bank details</h3>
    <dl class="mt-2 divide-y divide-sky-100 rounded-md bg-white px-4 text-sm ring-1 ring-sky-100">
        @foreach ($bankDetails as $row)
            <div class="flex flex-wrap justify-between gap-x-6 gap-y-0.5 py-2">
                <dt class="text-gray-500">{{ $row['label'] }}</dt>
                <dd class="font-mono font-medium break-words">{{ $row['value'] }}</dd>
            </div>
        @endforeach
    </dl>
@endif

@if ($instructions = $bankTransfer->instructions())
    <p class="mt-4 text-sm whitespace-pre-line text-gray-700">{{ $instructions }}</p>
@endif
