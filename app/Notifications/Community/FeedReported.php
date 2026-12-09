<?php

namespace App\Notifications\Community;

use App\Models\FeedReport;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * To the editors: a member reported a post or comment on the community feed.
 */
class FeedReported extends Notification
{
    public function __construct(public FeedReport $report) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $item = $this->report->post ?? $this->report->comment;
        $what = $this->report->feed_post_id ? 'post' : 'comment';
        $facts = [
            ['Reason', $this->report->reasonLabel()],
            ['Written by', $item?->user?->name ?? 'Unknown'],
            ['It says', Str::limit((string) $item?->body, 200)],
        ];
        if ($this->report->note) {
            $facts[] = ['Their note', $this->report->note];
        }

        return (new MailMessage)
            ->subject("A community {$what} was reported")
            ->greeting("Hello {$notifiable->first_name},")
            ->line("A member reported a {$what} on the community feed. It stays up until you decide: hide it, with a note to the writer, or keep it.")
            ->action('Open the reports', route('admin.community-reports.index'))
            ->markdown('notifications::email', ['facts' => $facts]);
    }
}
