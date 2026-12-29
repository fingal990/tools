<x-layouts.account title="Quotations">
    @if ($quotes->isEmpty())
        <p class="text-sm text-gray-600">You have no saved quotations yet.</p>
        <a href="{{ route('quote.create') }}" class="mt-3 inline-block text-sm font-semibold text-sky-600 hover:underline">Get a quotation for your screen →</a>
    @else
        <table class="w-full text-left text-sm">
            <thead class="border-b border-gray-200 text-gray-500">
                <tr>
                    <th class="py-2 font-medium">Quotation</th>
                    <th class="py-2 font-medium">Date</th>
                    <th class="py-2 font-medium">Screen</th>
                    <th class="py-2 font-medium">Status</th>
                    <th class="py-2 text-right font-medium">Total</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach ($quotes as $quote)
                    <tr>
                        <td class="py-3"><a href="{{ route('quotes.show', $quote) }}" class="font-medium text-indigo-600 hover:underline">{{ $quote->number }}</a></td>
                        <td class="py-3">{{ $quote->created_at->format('M j, Y') }}</td>
                        <td class="py-3">{{ $quote->summary['product_name'] ?? '' }} · {{ $quote->summary['cabinets'] ?? '' }} pcs</td>
                        <td class="py-3">{{ $quote->isSubmitted() ? 'Sent to sales' : 'Saved' }}</td>
                        <td class="py-3 text-right">{{ \App\Support\Money::format($quote->total) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="mt-6">{{ $quotes->links() }}</div>
    @endif
</x-layouts.account>
