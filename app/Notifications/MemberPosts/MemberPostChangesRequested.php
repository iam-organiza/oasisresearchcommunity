<?php

namespace App\Notifications\MemberPosts;

use App\Models\MemberPost;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the member: the editors asked for changes before publishing.
 */
class MemberPostChangesRequested extends Notification
{
    public function __construct(public MemberPost $post) {}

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
            ->subject("Changes asked for: {$this->post->title}")
            ->greeting("Hello {$notifiable->first_name},")
            ->line('The editors read your post and would like some changes before they publish it.')
            ->line('Their note: '.$this->post->editor_note)
            ->action('Open my post', route('membership.posts.edit', $this->post))
            ->line('Make the changes, then send it to the editors again.');
    }
}
