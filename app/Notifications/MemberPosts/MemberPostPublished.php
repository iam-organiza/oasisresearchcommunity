<?php

namespace App\Notifications\MemberPosts;

use App\Models\MemberPost;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the member: their post is in the Knowledge Base.
 */
class MemberPostPublished extends Notification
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
            ->subject("Published: {$this->post->title}")
            ->greeting("Hello {$notifiable->first_name},")
            ->line('The editors have published your post in the Knowledge Base, with your name and grade on it. Thank you for writing it.')
            ->action('Read it on the site', route('posts.show', (string) $this->post->post?->slug))
            ->line('From now on the editors look after it. To change something, reply to this email.');
    }
}
