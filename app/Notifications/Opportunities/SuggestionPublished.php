<?php

namespace App\Notifications\Opportunities;

use App\Models\Opportunity;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the member: the opportunity they suggested is on the board.
 */
class SuggestionPublished extends Notification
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
            ->subject("Your suggestion is on the board: {$this->opportunity->title}")
            ->greeting("Hello {$notifiable->first_name},")
            ->line('Thank you for suggesting this opportunity. The editors have published it, so other researchers can find it.')
            ->action('See it on the board', route('opportunities.show', $this->opportunity->slug));
    }
}
