<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Account created in the admin with a password the staff gave the customer. The e-mail never
 * contains the password: it points to the sign-in page and "Forgot password".
 */
class CustomerAccountCreated extends Notification
{
    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $store = (string) config('app.name');

        return (new MailMessage)
            ->subject("Your {$store} account is ready")
            ->greeting("Hi {$notifiable->name},")
            ->line("We have created an account for you at {$store}. Sign in with this e-mail address ({$notifiable->email}) and the password our team gave you.")
            ->action('Sign in', route('login'))
            ->line('No password yet, or forgot it? Choose a new one here: '.route('password.request'));
    }
}
