<x-auth-card title="Sign in">
    <form method="post" action="{{ route('login') }}" class="space-y-4">
        @csrf
        <x-form.input name="email" type="email" label="Email" autocomplete="email" required autofocus />
        <x-form.input name="password" type="password" label="Password" autocomplete="current-password" required />

        <div class="flex items-center justify-between text-sm">
            <label class="flex items-center gap-2">
                <input type="checkbox" name="remember" value="1" class="rounded border-gray-300">
                Remember me
            </label>
            <a href="{{ route('password.request') }}" class="text-indigo-600 hover:underline">Forgot your password?</a>
        </div>

        <x-form.button class="w-full">Sign in</x-form.button>
    </form>

    <p class="mt-6 text-center text-sm text-gray-600">
        New customer? <a href="{{ route('register') }}" class="font-medium text-indigo-600 hover:underline">Create an account</a>
    </p>
</x-auth-card>
