<x-layouts.account title="My Account">
    <div class="grid gap-6 sm:grid-cols-2">
        <section class="rounded-lg border border-gray-200 p-5">
            <h2 class="font-semibold">Profile</h2>
            <p class="mt-2 text-sm">{{ $user->name }}</p>
            <p class="text-sm text-gray-600">{{ $user->email }}</p>
            <a href="{{ route('account.profile.edit') }}" class="mt-3 inline-block text-sm text-indigo-600 hover:underline">Edit profile</a>
        </section>

        <section class="rounded-lg border border-gray-200 p-5">
            <h2 class="font-semibold">Default address</h2>
            @if ($defaultAddress)
                <address class="mt-2 text-sm not-italic text-gray-700">
                    @foreach ($defaultAddress->lines() as $line)
                        {{ $line }}<br>
                    @endforeach
                </address>
            @else
                <p class="mt-2 text-sm text-gray-600">You have not saved an address yet.</p>
            @endif
            <a href="{{ route('account.addresses.index') }}" class="mt-3 inline-block text-sm text-indigo-600 hover:underline">Manage addresses</a>
        </section>

        <section class="rounded-lg border border-gray-200 p-5 sm:col-span-2">
            <h2 class="font-semibold">Recent orders</h2>
            @if ($recentOrders->isEmpty())
                <p class="mt-2 text-sm text-gray-600">You have not placed any orders yet.</p>
            @else
                <ul class="mt-2 divide-y divide-gray-100 text-sm">
                    @foreach ($recentOrders as $order)
                        <li class="flex justify-between py-2">
                            <a href="{{ route('orders.show', $order) }}" class="text-indigo-600 hover:underline">#{{ $order->number }}</a>
                            <span class="text-gray-600">{{ $order->status->getLabel() }}</span>
                            <span>{{ \App\Support\Money::format($order->total) }}</span>
                        </li>
                    @endforeach
                </ul>
                <a href="{{ route('account.orders.index') }}" class="mt-3 inline-block text-sm text-indigo-600 hover:underline">All orders</a>
            @endif
        </section>
    </div>
</x-layouts.account>
