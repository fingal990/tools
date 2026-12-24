<x-auth-card title="Reset your password">
    <p class="mb-4 text-sm text-gray-600">Enter the email you signed up with and we will send you a link to choose a new password.</p>

    <form method="post" action="{{ route('password.email') }}" class="space-y-4">
        @csrf
        <x-form.input name="email" type="email" label="Email" autocomplete="email" required autofocus />
        <x-form.button class="w-full">Send reset link</x-form.button>
    </form>

    <p class="mt-6 text-center text-sm"><a href="{{ route('login') }}" class="text-indigo-600 hover:underline">Back to sign in</a></p>
</x-auth-card>
