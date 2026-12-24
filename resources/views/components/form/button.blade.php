<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex justify-center rounded-md bg-indigo-600 px-5 py-2.5 font-medium text-white hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 disabled:cursor-not-allowed disabled:bg-gray-300']) }}>
    {{ $slot }}
</button>
