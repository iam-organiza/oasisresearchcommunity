<?php

namespace App\Notifications\MemberPosts;

use App\Models\MemberPost;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the editors: a member sent a post for the Knowledge Base.
 */
class MemberPostSubmitted extends Notification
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
            ->subject("Member post to review: {$this->post->title}")
            ->greeting("Hello {$notifiable->first_name},")
            ->line('A member sent a post for the Knowledge Base. Read it, then publish it, ask for changes or decline it.')
            ->action('Review the post', route('admin.member-posts.show', $this->post))
            ->markdown('notifications::email', [
                'facts' => [
                    ['Post', $this->post->title],
                    ['Written by', $this->post->user->name],
                    ['Length', number_format($this->post->wordCount()).' words'],
                ],
            ]);
    }
}
