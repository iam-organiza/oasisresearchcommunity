<?php

namespace App\Notifications\Services;

use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the Registrar: a member asked for a service and needs a quote.
 */
class ServiceRequested extends Notification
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
        $facts = [
            ['Service', $this->request->service->label()],
            ['From', $this->request->user->name],
        ];
        if ($this->request->needed_by !== null) {
            $facts[] = ['Needed by', $this->request->needed_by->format('j M Y')];
        }

        return (new MailMessage)
            ->subject("Service request {$this->request->reference()}: {$this->request->service->label()}")
            ->greeting("Hello {$notifiable->first_name},")
            ->line('A member asked for a service at member rates. Read what they need and send them a quote.')
            ->action('Open the request', route('admin.service-requests.show', $this->request))
            ->markdown('notifications::email', ['facts' => $facts]);
    }
}
