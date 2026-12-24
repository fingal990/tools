<x-layouts.account title="Orders">
    @if ($orders->isEmpty())
        <p class="text-sm text-gray-600">You have not placed any orders yet.</p>
    @else
        <table class="w-full text-left text-sm">
            <thead class="border-b border-gray-200 text-gray-500">
                <tr>
                    <th class="py-2 font-medium">Order</th>
                    <th class="py-2 font-medium">Date</th>
                    <th class="py-2 font-medium">Status</th>
                    <th class="py-2 text-right font-medium">Total</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach ($orders as $order)
                    <tr>
                        <td class="py-3"><a href="{{ route('orders.show', $order) }}" class="font-medium text-indigo-600 hover:underline">#{{ $order->number }}</a></td>
                        <td class="py-3">{{ $order->created_at->format('M j, Y') }}</td>
                        <td class="py-3">{{ $order->status->getLabel() }}</td>
                        <td class="py-3 text-right">{{ \App\Support\Money::format($order->total) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="mt-6">{{ $orders->links() }}</div>
    @endif
</x-layouts.account>
