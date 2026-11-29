<?php

namespace App\Notifications\Account;

use App\Models\Charge;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * 7 days before the grace on an unpaid part of a subscription runs out.
 */
class SubscriptionPartLate extends Notification
{
    public function __construct(public Charge $charge) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $part = $this->charge->loadMissing('payments')->currentInstalment();
        $which = $part ? "part {$part['part']} of {$part['of']}" : 'a part';

        return (new MailMessage)
            ->subject("7 days left to pay {$which} of your subscription")
            ->greeting("Hello {$notifiable->first_name},")
            ->line(ucfirst($which).' of your yearly subscription is still unpaid, and there are 7 days left to pay it.')
            ->action('Pay this part', route('membership.account'))
            ->markdown('notifications::email', [
                'facts' => [
                    ['Still to pay', '₦'.number_format($part['left'] ?? $this->charge->balance())],
                    ['Was due', (string) ($part['due_on'] ?? $this->charge->due_on)?->format('j M Y')],
                    ['Pay by', (string) $this->charge->graceEndsOn()?->format('j M Y')],
                ],
                'whyTitle' => 'If it is not paid by then, your membership lapses',
                'why' => [
                    'Your portfolio page goes offline.',
                    'Anything you write stays in draft.',
                    'Member benefits, such as your free OASIS Journals publication, stop until you pay.',
                ],
                'next' => ['text' => 'Pay this part, or more, to keep your membership active. Your certificate stays yours either way.'],
            ]);
    }
}
