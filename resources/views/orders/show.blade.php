<x-layouts.storefront :title="'Order #'.$order->number" :noindex="true">
    <div class="mx-auto max-w-4xl px-4 py-8">
        <x-flash />

        @if ($errors->any())
            <div role="alert" class="mb-6 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                {{ $errors->first() }}
            </div>
        @endif

        @if ($order->paid_at && $order->status === \App\Enums\OrderStatus::Paid)
            <h1 class="text-3xl font-bold">Thank you for your order!</h1>
            <p class="mt-2 text-gray-600">We have received your payment and sent a confirmation to {{ $order->email }}. We will email you again when it ships.</p>
        @else
            <h1 class="text-3xl font-bold">Order #{{ $order->number }}</h1>
        @endif

        <dl class="mt-6 grid gap-4 rounded-lg border border-gray-200 p-5 text-sm sm:grid-cols-3">
            <div>
                <dt class="text-gray-500">Order number</dt>
                <dd class="font-medium">#{{ $order->number }}</dd>
            </div>
            <div>
                <dt class="text-gray-500">Placed</dt>
                <dd class="font-medium">{{ $order->created_at->format('M j, Y') }}</dd>
            </div>
            <div>
                <dt class="text-gray-500">Status</dt>
                <dd class="font-medium">{{ $order->statusLabel() }}</dd>
            </div>
            @if ($order->tracking_number)
                <div class="sm:col-span-3">
                    <dt class="text-gray-500">Tracking</dt>
                    <dd class="font-medium">
                        @if ($order->tracking_url)
                            <a href="{{ $order->tracking_url }}" rel="noopener noreferrer" target="_blank" class="text-indigo-600 hover:underline">{{ $order->tracking_number }}</a>
                        @else
                            {{ $order->tracking_number }}
                        @endif
                    </dd>
                </div>
            @endif
        </dl>

        @if ($order->collectsByBankTransfer())
            {{-- Staff-created order, or money already received: paid by bank transfer only, deposit first, then the balance. --}}
            @php($dueLabel = $order->depositDue() > 0 ? 'Deposit due' : ($order->hasDeposit() ? 'Balance due' : 'Amount due'))
            <section class="mt-6 rounded-lg border border-sky-200 bg-sky-50/60 p-5" aria-labelledby="bank-transfer-title">
                <h2 id="bank-transfer-title" class="font-semibold text-sky-900">Please pay by bank transfer</h2>
                <p class="mt-1 text-sm text-sky-900/80">
                    @if ($order->depositDue() > 0)
                        Please transfer the deposit below. We start production when the deposit arrives and email you; the balance is due before we ship.
                    @elseif ($order->status === \App\Enums\OrderStatus::InProduction)
                        We have received your deposit and your order is in production. Please transfer the balance below; we ship your order once it has arrived.
                    @else
                        Please transfer the amount below. We will email you once the full amount has arrived.
                    @endif
                </p>

                <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                    <div class="rounded-md bg-white p-3 ring-1 ring-sky-100">
                        <dt class="text-gray-500">{{ $dueLabel }}</dt>
                        <dd class="mt-0.5 text-lg font-bold">{{ \App\Support\Money::format($order->amountDueNow()) }} <span class="text-sm font-medium text-gray-500">{{ $order->currency }}</span></dd>
                    </div>
                    <div class="rounded-md bg-white p-3 ring-1 ring-sky-100">
                        <dt class="text-gray-500">Payment reference</dt>
                        <dd class="mt-0.5 text-lg font-bold">Order #{{ $order->number }}</dd>
                    </div>
                </dl>

                <dl class="mt-3 divide-y divide-sky-100 rounded-md bg-white px-4 text-sm ring-1 ring-sky-100">
                    <div class="flex justify-between gap-6 py-2"><dt class="text-gray-500">Order total</dt><dd class="font-medium">{{ \App\Support\Money::format($order->total) }}</dd></div>
                    @if ($order->hasDeposit())
                        <div class="flex justify-between gap-6 py-2"><dt class="text-gray-500">Deposit</dt><dd class="font-medium">{{ \App\Support\Money::format($order->deposit_amount) }}{{ $order->deposit_paid_at ? ' (received)' : '' }}</dd></div>
                    @endif
                    @if ($order->amount_paid > 0)
                        <div class="flex justify-between gap-6 py-2"><dt class="text-gray-500">Received so far</dt><dd class="font-medium text-green-700">{{ \App\Support\Money::format($order->amount_paid) }}</dd></div>
                    @endif
                    @if ($order->depositDue() > 0)
                        {{-- Before the deposit: the balance is what is left after it, not everything still unpaid. --}}
                        <div class="flex justify-between gap-6 py-2"><dt class="text-gray-500">Balance, due before shipping</dt><dd class="font-semibold">{{ \App\Support\Money::format($order->total - $order->deposit_amount) }}</dd></div>
                    @else
                        <div class="flex justify-between gap-6 py-2"><dt class="text-gray-500">Balance due</dt><dd class="font-semibold">{{ \App\Support\Money::format($order->balanceDue()) }}</dd></div>
                    @endif
                </dl>

                @if ($order->payment_terms)
                    <p class="mt-4 text-sm text-gray-700"><span class="font-semibold text-gray-900">Payment terms:</span> <span class="whitespace-pre-line">{{ $order->payment_terms }}</span></p>
                @endif

                @include('orders.partials.bank-details')
            </section>
        @elseif ($order->isAwaitingPayment() && $order->payment_method === 'bank_transfer')
            {{-- Bank transfer (T/T): details to wire the money; an admin confirms it when it arrives. --}}
            <section class="mt-6 rounded-lg border border-sky-200 bg-sky-50/60 p-5" aria-labelledby="bank-transfer-title">
                <h2 id="bank-transfer-title" class="font-semibold text-sky-900">Please pay by bank transfer</h2>
                <p class="mt-1 text-sm text-sky-900/80">
                    Transfer the amount below by {{ $order->expires_at->format('M j, Y') }} ({{ $order->expires_at->timezoneName }}). We are holding your items until then; after that the order is canceled.
                    We will email you as soon as the payment arrives.
                </p>

                <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                    <div class="rounded-md bg-white p-3 ring-1 ring-sky-100">
                        <dt class="text-gray-500">Amount to pay</dt>
                        <dd class="mt-0.5 text-lg font-bold">{{ \App\Support\Money::format($order->total) }} <span class="text-sm font-medium text-gray-500">{{ $order->currency }}</span></dd>
                    </div>
                    <div class="rounded-md bg-white p-3 ring-1 ring-sky-100">
                        <dt class="text-gray-500">Payment reference</dt>
                        <dd class="mt-0.5 text-lg font-bold">Order #{{ $order->number }}</dd>
                    </div>
                </dl>

                @include('orders.partials.bank-details')

                @php($online = array_diff_key($gateways, ['bank_transfer' => true]))
                @if ($online !== [])
                    <form method="post" action="{{ route('orders.pay', $order) }}" class="mt-5 flex flex-wrap items-center gap-3 border-t border-sky-100 pt-4 text-sm">
                        @csrf
                        <span class="text-gray-600">Prefer to pay online?</span>
                        <label for="payment_method" class="sr-only">Payment method</label>
                        <select id="payment_method" name="payment_method" class="rounded-md border border-gray-300 px-3 py-2 text-sm">
                            @foreach ($online as $id => $gateway)
                                <option value="{{ $id }}">{{ $gateway->label() }}</option>
                            @endforeach
                        </select>
                        <x-form.button>Pay {{ \App\Support\Money::format($order->total) }}</x-form.button>
                    </form>
                @endif
            </section>
        @elseif ($order->isAwaitingPayment())
            <section class="mt-6 rounded-lg border border-amber-200 bg-amber-50 p-5">
                <h2 class="font-semibold text-amber-900">This order is waiting for payment</h2>
                <p class="mt-1 text-sm text-amber-800">
                    We are holding your items until {{ $order->expires_at->isSameDay(now()) ? $order->expires_at->format('g:i A') : $order->expires_at->format('M j, Y g:i A') }} ({{ $order->expires_at->timezoneName }}). After that the order is canceled.
                </p>
                @if ($gateways !== [])
                    <form method="post" action="{{ route('orders.pay', $order) }}" class="mt-4 flex flex-wrap items-center gap-3">
                        @csrf
                        <label for="payment_method" class="sr-only">Payment method</label>
                        <select id="payment_method" name="payment_method" class="rounded-md border border-gray-300 px-3 py-2 text-sm">
                            @foreach ($gateways as $id => $gateway)
                                <option value="{{ $id }}" @selected($order->payment_method === $id)>{{ $gateway->label() }}</option>
                            @endforeach
                        </select>
                        <x-form.button>Pay {{ \App\Support\Money::format($order->total) }}</x-form.button>
                    </form>
                @endif
            </section>
        @elseif ($order->status === \App\Enums\OrderStatus::Canceled)
            <p class="mt-6 rounded-md border border-gray-200 bg-gray-50 px-4 py-3 text-sm text-gray-700">This order was canceled.</p>
        @endif

        <section class="mt-8">
            <h2 class="text-lg font-semibold">Items</h2>
            <ul class="mt-3 divide-y divide-gray-200 border-y border-gray-200 text-sm">
                @foreach ($order->items as $item)
                    <li class="flex justify-between gap-4 py-3">
                        <span>
                            {{ $item->name }}
                            @if ($item->variant_name)
                                <span class="text-gray-500">({{ $item->variant_name }})</span>
                            @endif
                            <span class="text-gray-500">× {{ $item->quantity }}</span>
                            @if ($item->note)
                                <span class="block text-xs text-gray-500">{{ $item->note }}</span>
                            @endif
                        </span>
                        <span>{{ \App\Support\Money::format($item->line_total) }}</span>
                    </li>
                @endforeach
            </ul>

            <dl class="ml-auto mt-4 max-w-xs space-y-2 text-sm">
                <div class="flex justify-between"><dt>Subtotal</dt><dd>{{ \App\Support\Money::format($order->subtotal) }}</dd></div>
                @if ($order->discount_total > 0)
                    <div class="flex justify-between text-green-700"><dt>Discount{{ $order->coupon_code ? ' ('.$order->coupon_code.')' : '' }}</dt><dd>−{{ \App\Support\Money::format($order->discount_total) }}</dd></div>
                @endif
                <div class="flex justify-between"><dt>Shipping ({{ $order->shipping_method_name }})</dt><dd>{{ \App\Support\Money::format($order->shipping_total) }}</dd></div>
                @if ($order->tax_total > 0)
                    <div class="flex justify-between"><dt>{{ $order->tax_name ?? 'Tax' }}</dt><dd>{{ \App\Support\Money::format($order->tax_total) }}</dd></div>
                @endif
                <div class="flex justify-between border-t border-gray-200 pt-2 text-base font-semibold"><dt>Total</dt><dd>{{ \App\Support\Money::format($order->total) }}</dd></div>
            </dl>
        </section>

        <section class="mt-8 text-sm">
            <h2 class="text-lg font-semibold">Shipping address</h2>
            <address class="mt-2 not-italic text-gray-700">
                @foreach ($order->shippingAddressLines() as $line)
                    {{ $line }}<br>
                @endforeach
            </address>
        </section>

        <a href="{{ route('home') }}" class="mt-10 inline-block text-sm text-indigo-600 hover:underline">Continue shopping</a>
    </div>
</x-layouts.storefront>
