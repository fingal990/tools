<x-auth-card title="Create an account">
    <form method="post" action="{{ route('register') }}" class="space-y-4">
        @csrf
        <x-form.input name="name" label="Full name" autocomplete="name" required autofocus />
        <x-form.input name="email" type="email" label="Email" autocomplete="email" required />
        <x-form.input name="password" type="password" label="Password" autocomplete="new-password" hint="At least 8 characters." required />
        <x-form.input name="password_confirmation" type="password" label="Confirm password" autocomplete="new-password" required />

        <x-form.button class="w-full">Create account</x-form.button>
    </form>

    <p class="mt-6 text-center text-sm text-gray-600">
        Already have an account? <a href="{{ route('login') }}" class="font-medium text-indigo-600 hover:underline">Sign in</a>
    </p>
</x-auth-card>
