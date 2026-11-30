<?php

namespace App\Notifications\MemberPosts;

use App\Models\MemberPost;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the member: the editors decided not to publish their post, and why.
 */
class MemberPostDeclined extends Notification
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
            ->subject("About your post: {$this->post->title}")
            ->greeting("Hello {$notifiable->first_name},")
            ->line('Thank you for writing for the Knowledge Base. The editors decided not to publish this post.')
            ->line('Their reason: '.$this->post->editor_note)
            ->action('My posts', route('membership.posts.index'));
    }
}
