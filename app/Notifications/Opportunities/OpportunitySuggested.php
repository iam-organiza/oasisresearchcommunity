<?php

namespace App\Notifications\Opportunities;

use App\Models\Opportunity;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the editors: a member suggested an opportunity.
 */
class OpportunitySuggested extends Notification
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
            ->subject("Opportunity suggested: {$this->opportunity->title}")
            ->greeting("Hello {$notifiable->first_name},")
            ->line('A member suggested an opportunity for the board. Check it, then publish or decline it.')
            ->action('Review the suggestion', route('admin.opportunities.edit', $this->opportunity))
            ->markdown('notifications::email', [
                'facts' => [
                    ['Opportunity', $this->opportunity->title],
                    ['Offered by', $this->opportunity->organisation],
                    ['Suggested by', (string) $this->opportunity->suggester?->name],
                    ['Closes', $this->opportunity->closes_on->format('j M Y')],
                    ...($this->opportunity->suggestion_note ? [['Their note', $this->opportunity->suggestion_note]] : []),
                ],
            ]);
    }
}
