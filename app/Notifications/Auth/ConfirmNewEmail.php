<?php

namespace App\Notifications\Auth;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To a new address someone entered in Settings: clicking the link is what
 * makes it their sign-in address. Until then the old one stays in use.
 */
class ConfirmNewEmail extends Notification
{
    public function __construct(public string $firstName, public string $url) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Confirm your new email address')
            ->greeting("Hello {$this->firstName},")
            ->line('You asked to use this address for your '.config('app.name').' account. Confirm it and it becomes the address you sign in with and hear from us at.')
            ->action('Confirm this address', $this->url)
            ->markdown('notifications::email', [
                'facts' => [
                    ['Link works for', config('auth.verification.expire', 60).' minutes'],
                ],
                'next' => [
                    'title' => 'Not you?',
                    'text' => 'Ignore this email. Nothing changes unless the link is clicked.',
                ],
            ]);
    }
}
