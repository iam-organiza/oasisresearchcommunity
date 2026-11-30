<?php

namespace App\Notifications\Opportunities;

use App\Models\Opportunity;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the member: the editors did not publish their suggestion, and why.
 */
class SuggestionDeclined extends Notification
{
    public function __construct(public Opportunity $opportunity) {}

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
            ->subject("About your suggestion: {$this->opportunity->title}")
            ->greeting("Hello {$notifiable->first_name},")
            ->line('Thank you for suggesting this opportunity. The editors decided not to put it on the board.')
            ->line('Their reason: '.$this->opportunity->decline_reason)
            ->action('Suggest another', route('membership.opportunities.suggest'));
    }
}
