<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Account created in the admin (客户管理 → 添加客户): a link to set the password (7 days).
 * Sent right away (not queued), so the admin sees it when it fails.
 */
class CustomerInvitation extends Notification
{
    public function __construct(public string $token) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function url(User $user): string
    {
        return route('account.setup', ['token' => $this->token, 'email' => $user->email]);
    }

    public function toMail(User $notifiable): MailMessage
    {
        $store = (string) config('app.name');
        $days = (int) round(config('auth.passwords.invites.expire') / 1440);

        return (new MailMessage)
            ->subject("Your {$store} account is ready")
            ->greeting("Hi {$notifiable->name},")
            ->line("We have created an account for you at {$store}. Set a password to sign in, follow your orders and quotes, and check out faster.")
            ->action('Set your password', $this->url($notifiable))
            ->line("This link works for {$days} days. After that, use \"Forgot password\" on the sign-in page or ask us for a new invitation.")
            ->line('If you did not expect this e-mail, you can ignore it.');
    }
}
