<x-layouts.account title="Wishlist">
    @if ($products->isEmpty())
        <p class="text-sm text-gray-600">Your wishlist is empty. Tap “Save to wishlist” on any product to keep it here.</p>
    @else
        <ul class="grid grid-cols-2 gap-x-6 gap-y-10 sm:grid-cols-3">
            @foreach ($products as $product)
                <li>
                    @if ($product->is_active)
                        <x-product-card :product="$product" />
                    @else
                        <p class="font-medium">{{ $product->name }}</p>
                        <p class="text-sm text-gray-500">No longer available.</p>
                    @endif
                    <form method="post" action="{{ route('wishlist.toggle', $product) }}" class="mt-2">
                        @csrf
                        <button type="submit" class="text-sm text-gray-500 hover:text-red-600">Remove</button>
                    </form>
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.account>
