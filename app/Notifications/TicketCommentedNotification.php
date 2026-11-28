<?php

namespace App\Notifications;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TicketCommentedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Ticket $ticket, public User $author) {}

    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("New reply on {$this->ticket->number}")
            ->line("{$this->author->name} replied to: {$this->ticket->subject}")
            ->action('View conversation', route('tickets.show', $this->ticket));
    }

    public function toDatabase(object $notifiable): array
    {
        return ['title' => '工單有新回覆', 'message' => "{$this->author->name} · {$this->ticket->number}", 'url' => route('tickets.show', $this->ticket)];
    }
}
