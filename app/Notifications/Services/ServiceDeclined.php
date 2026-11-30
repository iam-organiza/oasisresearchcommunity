<?php

namespace App\Notifications\Services;

use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the member: OASIS cannot take the request on, and why.
 */
class ServiceDeclined extends Notification
{
    public function __construct(public ServiceRequest $request) {}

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
            ->subject("About your request {$this->request->reference()}")
            ->greeting("Hello {$notifiable->first_name},")
            ->line('We are sorry: we cannot take on your request for '.strtolower($this->request->service->label()).'.')
            ->line('The reason: '.$this->request->decline_reason)
            ->line('Nothing is owed for it; any unpaid fee has been taken off your account.')
            ->action('My service requests', route('membership.services.index'));
    }
}
