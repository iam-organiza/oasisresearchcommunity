<?php

namespace App\Notifications\Membership;

use App\Models\UpgradeRequest;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the registrar: a member has asked to move up a grade.
 */
class UpgradeRequestWaiting extends Notification
{
    public function __construct(public UpgradeRequest $request) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $name = $this->request->user->name;
        $files = $this->request->documents()->count();

        return (new MailMessage)
            ->subject("Upgrade request: {$name}")
            ->greeting("Hello {$notifiable->first_name},")
            ->line("{$name} has asked to move up to {$this->request->requested_grade->label()}, with their reasons".($files > 0 ? ' and evidence.' : '.'))
            ->action('Open the request', route('admin.upgrade-requests.show', $this->request))
            ->markdown('notifications::email', [
                'facts' => [
                    ['Member', $name],
                    ['Grade now', $this->request->current_grade->label()],
                    ['Asking for', $this->request->requested_grade->label()],
                    ['Files', $files > 0 ? (string) $files : 'None'],
                ],
                'next' => ['text' => 'Approve it, which offers the upgrade at the usual price, or decline it with a reason they will see.'],
            ]);
    }
}
