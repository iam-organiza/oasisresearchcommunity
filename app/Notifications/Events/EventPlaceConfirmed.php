<?php

namespace App\Notifications\Events;

use App\Models\EventRegistration;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A place is confirmed: free at once, paid once the fee is settled. Carries
 * the online link for online and hybrid events.
 */
class EventPlaceConfirmed extends Notification
{
    public function __construct(public EventRegistration $registration) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $event = $this->registration->event;

        return (new MailMessage)
            ->subject("Your place at {$event->title}")
            ->greeting("Hello {$notifiable->first_name},")
            ->line('Your place is confirmed. We look forward to seeing you.')
            ->action('Open My events', route('membership.events'))
            ->markdown('notifications::email', [
                'facts' => EventFacts::for($this->registration, withLink: true),
                'next' => ['text' => 'We will remind you the day before. Your event details and the online link stay on My events.'],
            ]);
    }
}
