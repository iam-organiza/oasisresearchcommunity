<?php

namespace App\Notifications\Account;

use App\Account\DuesPlan;
use App\Models\Charge;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A week before a part of a subscription paid in parts falls due (or on
 * the day, when the plan was chosen too late for a week's notice).
 */
class SubscriptionPartDue extends Notification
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
        $which = $part ? "Part {$part['part']} of {$part['of']}" : 'A part';
        $on = $part['due_on'] ?? $this->charge->due_on;
        $today = $on !== null && ! $on->isFuture();

        return (new MailMessage)
            ->subject($today ? "{$which} of your subscription is due" : "{$which} of your subscription is due on {$on?->format('j M')}")
            ->greeting("Hello {$notifiable->first_name},")
            ->line($today
                ? "{$which} of your OASIS Research Community subscription is due today."
                : "{$which} of your OASIS Research Community subscription is due in ".DuesPlan::REMINDER_DAYS.' days.')
            ->action('Pay this part', route('membership.account'))
            ->markdown('notifications::email', [
                'facts' => [
                    ['To pay', '₦'.number_format($part['left'] ?? $this->charge->balance())],
                    ['Due', (string) $on?->format('j M Y')],
                    ['Pay by', (string) $this->charge->graceEndsOn()?->format('j M Y')],
                ],
                'next' => ['text' => 'You chose to pay your ₦'.number_format($this->charge->amount).' subscription '.lcfirst(DuesPlan::label($this->charge->parts)).'. '
                    .'You can pay more than this part at any time, and change your plan on your Fees and payments page for subscriptions not yet due. '
                    .'If a part is unpaid after its pay-by date, your membership lapses until you pay it.'],
            ]);
    }
}
