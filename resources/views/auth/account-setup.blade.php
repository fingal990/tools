<x-auth-card title="Set up your account">
    <p class="mb-5 text-sm text-gray-600">
        Welcome to {{ config('app.name') }}! Choose a password for your account. You will use it with your e-mail address to sign in.
    </p>
    <form method="post" action="{{ route('account.setup.store') }}" class="space-y-4">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-form.input name="email" type="email" label="Email" :value="old('email', $email)" autocomplete="email" required />
        <x-form.input name="password" type="password" label="Password" autocomplete="new-password" required autofocus />
        <x-form.input name="password_confirmation" type="password" label="Confirm password" autocomplete="new-password" required />
        <x-form.button class="w-full">Set password and sign in</x-form.button>
    </form>
    <p class="mt-5 text-center text-xs text-gray-500">
        Link expired? <a href="{{ route('password.request') }}" class="font-medium text-indigo-600 hover:underline">Reset your password</a> instead.
    </p>
</x-auth-card>
