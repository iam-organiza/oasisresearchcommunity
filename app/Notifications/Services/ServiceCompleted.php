<?php

namespace App\Notifications\Services;

use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the member: their service is done.
 */
class ServiceCompleted extends Notification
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
            ->subject("Completed: {$this->request->service->label()} ({$this->request->reference()})")
            ->greeting("Hello {$notifiable->first_name},")
            ->line('We have finished your request. Thank you for choosing OASIS.')
            ->line((string) $this->request->completion_note)
            ->action('My service requests', route('membership.services.index'));
    }
}
