<x-auth-card title="Choose a new password">
    <form method="post" action="{{ route('password.update') }}" class="space-y-4">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-form.input name="email" type="email" label="Email" :value="$email" autocomplete="email" required />
        <x-form.input name="password" type="password" label="New password" autocomplete="new-password" required autofocus />
        <x-form.input name="password_confirmation" type="password" label="Confirm new password" autocomplete="new-password" required />
        <x-form.button class="w-full">Reset password</x-form.button>
    </form>
</x-auth-card>
