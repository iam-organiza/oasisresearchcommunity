<?php

namespace App\Notifications\Events;

use App\Models\EventRegistration;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * OASIS cancelled an event someone had a place at. Anyone who paid is
 * refunded by the Registrar, by hand.
 */
class EventCancelled extends Notification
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
        $paid = $this->registration->price > 0;

        return (new MailMessage)
            ->subject("Cancelled: {$event->title}")
            ->greeting("Hello {$notifiable->first_name},")
            ->line('We are sorry to tell you that this event is cancelled.')
            ->line((string) $event->cancel_reason)
            ->action('See the event page', route('events.show', $event->slug))
            ->markdown('notifications::email', [
                'facts' => EventFacts::for($this->registration, withLink: false),
                'next' => ['text' => $paid
                    ? 'The Registrar will contact you about refunding the '.$this->registration->priceLabel().' you paid.'
                    : 'You do not need to do anything.'],
            ]);
    }
}
