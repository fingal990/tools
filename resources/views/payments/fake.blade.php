<x-layouts.storefront title="Test payment" :noindex="true">
    <div class="mx-auto max-w-md px-4 py-16 text-center">
        <p class="text-xs font-semibold uppercase tracking-wide text-amber-600">Test mode, no money is charged</p>
        <h1 class="mt-2 text-2xl font-bold">Pay for order #{{ $order->number }}</h1>
        <p class="mt-4 text-3xl font-semibold">{{ \App\Support\Money::format($order->total) }}</p>

        <form method="post" action="{{ route('payments.fake.complete', $order) }}" class="mt-8">
            @csrf
            <x-form.button class="w-full">Complete test payment</x-form.button>
        </form>
        <a href="{{ route('orders.show', $order) }}" class="mt-4 inline-block text-sm text-gray-600 hover:underline">Cancel and go back</a>
    </div>
</x-layouts.storefront>
