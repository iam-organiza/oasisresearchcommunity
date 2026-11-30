<?php

namespace App\Notifications\Events;

use App\Models\EventRegistration;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The day before an event, to people with a confirmed place.
 */
class EventReminder extends Notification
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
            ->subject("Tomorrow: {$event->title}")
            ->greeting("Hello {$notifiable->first_name},")
            ->line('A reminder that your event is tomorrow.')
            ->action('Open My events', route('membership.events'))
            ->markdown('notifications::email', [
                'facts' => EventFacts::for($this->registration, withLink: true),
            ]);
    }
}
