<?php

namespace App\Notifications\Membership;

use App\Models\UpgradeRequest;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the member: their request to move up a grade was declined, and why.
 */
class UpgradeRequestDeclined extends Notification
{
    public function __construct(public UpgradeRequest $request) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your request to move up a grade')
            ->greeting("Hello {$notifiable->first_name},")
            ->line("The Registrar has not approved your request to move up to {$this->request->requested_grade->label()} this time. You stay a {$this->request->current_grade->label()}.")
            ->action('See your request', route('membership.upgrade'))
            ->markdown('notifications::email', [
                'quote' => [['label' => 'The reason', 'text' => (string) $this->request->decision_note]],
                'next' => ['title' => 'Asking again', 'text' => 'You can ask again once you have what the Registrar mentions.'],
            ]);
    }
}
