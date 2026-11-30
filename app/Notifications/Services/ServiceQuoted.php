<?php

namespace App\Notifications\Services;

use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the member: the quote for their service request.
 */
class ServiceQuoted extends Notification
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
            ->subject("Your quote for {$this->request->service->label()}")
            ->greeting("Hello {$notifiable->first_name},")
            ->line('Here is our quote for your request, at the member rate.')
            ->line((string) $this->request->quote_note)
            ->action('Accept or decline the quote', route('membership.services.index'))
            ->markdown('notifications::email', [
                'facts' => [
                    ['Request', $this->request->reference().', '.$this->request->service->label()],
                    ['Price', '₦'.number_format((int) $this->request->quote_amount)],
                ],
                'next' => ['text' => 'If you accept, the fee goes on your fees and payments page, to pay online or by bank transfer. We start once it is paid.'],
            ]);
    }
}
