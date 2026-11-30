<?php

namespace App\Notifications\Services;

use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the Registrar: the member accepted the quote; the fee is on their account.
 */
class ServiceQuoteAccepted extends Notification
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
            ->subject("Quote accepted: {$this->request->reference()}")
            ->greeting("Hello {$notifiable->first_name},")
            ->line("{$this->request->user->name} accepted the quote of ₦".number_format((int) $this->request->quote_amount).' for '.strtolower($this->request->service->label()).'. The fee is on their account. The request shows as in progress once it is paid.')
            ->action('Open the request', route('admin.service-requests.show', $this->request));
    }
}
