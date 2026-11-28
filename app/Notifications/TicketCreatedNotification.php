<?php

namespace App\Notifications;

use App\Models\Ticket;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TicketCreatedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Ticket $ticket) {}

    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("New support ticket {$this->ticket->number}")
            ->line("{$this->ticket->requester->name} opened: {$this->ticket->subject}")
            ->action('View ticket', route('tickets.show', $this->ticket));
    }

    public function toDatabase(object $notifiable): array
    {
        return ['title' => '新工單', 'message' => "{$this->ticket->number} · {$this->ticket->subject}", 'url' => route('tickets.show', $this->ticket)];
    }
}
