<?php

namespace App\Notifications\Community;

use App\Models\FeedComment;
use App\Models\FeedPost;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * To the writer: the editors hid their post or comment on the community feed, and why.
 */
class FeedItemHidden extends Notification
{
    public function __construct(public FeedPost|FeedComment $item) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $what = $this->item instanceof FeedPost ? 'post' : 'comment';

        return (new MailMessage)
            ->subject("Your community {$what} was hidden")
            ->greeting("Hello {$notifiable->first_name},")
            ->line("The editors hid your {$what} on the community feed after a member reported it. Other members can no longer see it.")
            ->line('Their reason: '.$this->item->hidden_reason)
            ->line('You wrote: "'.Str::limit($this->item->body, 300).'"')
            ->line('If you think this was a mistake, write to OASIS from the Contact section of the website.')
            ->action('Go to the community feed', route('membership.community'));
    }
}
