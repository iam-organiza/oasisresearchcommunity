<?php

namespace App\Notifications\Auth;

use App\Account\EmailChange;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the address being replaced: once when the change is asked for (with a
 * link to stop it) and once when it is done, so a change made by someone
 * else does not go unnoticed.
 */
class EmailChangeNotice extends Notification
{
    public const REQUESTED = 'requested';

    public const DONE = 'done';

    /**
     * @param  self::REQUESTED|self::DONE  $stage
     */
    public function __construct(
        public string $stage,
        public string $newEmail,
        public ?string $stopUrl = null,
        public ?string $firstName = null,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $name = $this->firstName ?? $notifiable->first_name ?? null;
        $support = config('oasis.support_email');

        $message = (new MailMessage)->greeting($name ? "Hello {$name}," : 'Hello,');

        if ($this->stage === self::REQUESTED) {
            return $message
                ->subject('Your email address is being changed')
                ->line('A request was made, while signed in to your '.config('app.name').' account, to change its email address to the one below. It changes only once that address is confirmed; until then we keep using this one.')
                ->line('If this was you, there is nothing more to do.')
                ->action('Stop this change', (string) $this->stopUrl)
                ->markdown('notifications::email', [
                    'facts' => [
                        ['New address', $this->newEmail],
                        ['Stop link works for', EmailChange::CANCEL_DAYS.' days'],
                    ],
                    'next' => [
                        'title' => 'Not you?',
                        'text' => "Stop the change, then reset your password from the sign-in page, which logs everyone else out. Tell us at {$support} so we can check the account.",
                    ],
                ]);
        }

        return $message
            ->subject('Your email address has been changed')
            ->line('Your '.config('app.name').' account now uses the address below. We will not send anything more to this one.')
            ->markdown('notifications::email', [
                'facts' => [
                    ['New address', $this->newEmail],
                ],
                'next' => [
                    'title' => 'Not you?',
                    'text' => "Write to us at {$support} from this address straight away so we can look into it.",
                ],
            ]);
    }
}
