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

    <section class="mt-12 max-w-lg rounded-lg border border-red-200 p-5">
        <h2 class="text-lg font-semibold text-red-700">Delete account</h2>
        <p class="mt-2 text-sm text-gray-600">
            This permanently deletes your account, saved addresses and cart. Records of past orders are kept because tax law requires it, but they are no longer linked to an account.
        </p>
        <form method="post" action="{{ route('account.profile.destroy') }}" class="mt-4 space-y-4" onsubmit="return confirm('Delete your account? This cannot be undone.')">
            @csrf
            @method('delete')
            <x-form.input name="current_password" type="password" label="Confirm with your password" bag="deleteAccount" id="delete_current_password" autocomplete="current-password" required />
            <button type="submit" class="inline-flex justify-center rounded-md bg-red-600 px-5 py-2.5 font-medium text-white hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-red-500 focus:ring-offset-2">Delete my account</button>
        </form>
    </section>
</x-layouts.account>
