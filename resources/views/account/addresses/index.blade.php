<x-layouts.account title="Addresses">
    <a href="{{ route('account.addresses.create') }}" class="inline-flex rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">Add address</a>

    @if ($addresses->isEmpty())
        <p class="mt-6 text-sm text-gray-600">You have not saved any addresses yet.</p>
    @else
        <ul class="mt-6 grid gap-4 sm:grid-cols-2">
            @foreach ($addresses as $address)
                <li class="rounded-lg border p-5 {{ $address->is_default ? 'border-indigo-300' : 'border-gray-200' }}">
                    @if ($address->is_default)
                        <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-indigo-600">Default</p>
                    @endif
                    <address class="text-sm not-italic text-gray-700">
                        @foreach ($address->lines() as $line)
                            {{ $line }}<br>
                        @endforeach
                    </address>

                    <div class="mt-4 flex flex-wrap gap-4 text-sm">
                        <a href="{{ route('account.addresses.edit', $address->id) }}" class="text-indigo-600 hover:underline">Edit</a>
                        @unless ($address->is_default)
                            <form method="post" action="{{ route('account.addresses.default', $address->id) }}">
                                @csrf
                                <button type="submit" class="text-indigo-600 hover:underline">Make default</button>
                            </form>
                        @endunless
                        <form method="post" action="{{ route('account.addresses.destroy', $address->id) }}" onsubmit="return confirm('Delete this address?')">
                            @csrf
                            @method('delete')
                            <button type="submit" class="text-red-600 hover:underline">Delete</button>
                        </form>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</x-layouts.account>
