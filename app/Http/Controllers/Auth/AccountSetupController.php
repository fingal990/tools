<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\CustomerInvitations;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

/**
 * The link in the invitation e-mail (accounts created in the admin): the customer chooses a
 * password, which also confirms the e-mail address, and is signed in.
 */
class AccountSetupController extends Controller
{
    public function create(Request $request, string $token): View
    {
        return view('auth.account-setup', [
            'token' => $token,
            'email' => $request->string('email')->toString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);

        $user = User::query()->where('email', mb_strtolower(trim((string) $request->input('email'))))->first();

        if ($user !== null && ! $user->isActive()) {
            return back()->withInput($request->only('email'))->withErrors(['email' => 'This account has been disabled. Please contact us.']);
        }

        $signedIn = null;

        $status = Password::broker(CustomerInvitations::BROKER)->reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) use (&$signedIn): void {
                $verified = $user->email_verified_at === null;

                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                    'email_verified_at' => $user->email_verified_at ?? now(),
                    'invited_at' => null,
                ])->save();

                event(new PasswordReset($user));

                if ($verified) {
                    event(new Verified($user));
                }

                $signedIn = $user;
            },
        );

        if ($status !== Password::PASSWORD_RESET || ! $signedIn instanceof User) {
            return back()->withInput($request->only('email'))->withErrors([
                'email' => 'This link has expired or was already used. Use "Forgot password" on the sign-in page, or contact us for a new invitation.',
            ]);
        }

        Auth::guard('web')->login($signedIn);
        $request->session()->regenerate();

        return redirect()->route('account.index')->with('status', 'Welcome! Your password is set and your account is ready.');
    }
}
