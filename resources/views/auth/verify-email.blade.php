<x-auth-card title="Verify your email">
    <p class="text-sm text-gray-600">
        We sent a verification link to <strong>{{ auth('web')->user()->email }}</strong>. Click the link in that email to finish setting up your account.
    </p>

    <form method="post" action="{{ route('verification.send') }}" class="mt-6">
        @csrf
        <x-form.button>Resend verification email</x-form.button>
    </form>
</x-auth-card>
