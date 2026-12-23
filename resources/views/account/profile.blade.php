<x-layouts.account title="Profile & password">
    <section class="max-w-lg">
        <h2 class="text-lg font-semibold">Profile</h2>
        <form method="post" action="{{ route('account.profile.update') }}" class="mt-4 space-y-4">
            @csrf
            @method('put')
            <x-form.input name="name" label="Full name" :value="$user->name" autocomplete="name" required />
            <x-form.input name="email" type="email" label="Email" :value="$user->email" autocomplete="email" required hint="Changing your email requires verifying the new address." />
            <x-form.button>Save profile</x-form.button>
        </form>
    </section>

    <section class="mt-12 max-w-lg">
        <h2 class="text-lg font-semibold">Change password</h2>
        <form method="post" action="{{ route('account.password.update') }}" class="mt-4 space-y-4">
            @csrf
            @method('put')
            <x-form.input name="current_password" type="password" label="Current password" bag="password" autocomplete="current-password" required />
            <x-form.input name="password" type="password" label="New password" bag="password" autocomplete="new-password" id="new_password" required />
            <x-form.input name="password_confirmation" type="password" label="Confirm new password" bag="password" autocomplete="new-password" required />
            <x-form.button>Change password</x-form.button>
        </form>
    </section>
</x-layouts.account>
