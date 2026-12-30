<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\CustomerInvitation;
use Illuminate\Support\Facades\Password;

/**
 * Invitation e-mails for accounts created in the admin: a 7-day link to set the password
 * (password broker "invites", table customer_invitation_tokens). A new invitation replaces the old link.
 */
class CustomerInvitations
{
    public const BROKER = 'invites';

    /**
     * @throws \Throwable when the e-mail cannot be sent
     */
    public function send(User $user): void
    {
        $token = Password::broker(self::BROKER)->createToken($user);

        $user->forceFill(['invited_at' => now()])->save();
        $user->notify(new CustomerInvitation($token));
    }
}
