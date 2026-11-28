<?php

namespace App\Notifications;

use App\Models\Ticket;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TicketStatusChangedNotification extends Notification implements ShouldQueue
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
            ->subject("Ticket {$this->ticket->number} status updated")
            ->line("The status is now {$this->ticket->status}.")
            ->action('View ticket', route('tickets.show', $this->ticket));
    }

    public function toDatabase(object $notifiable): array
    {
        return ['title' => '工單狀態已更新', 'message' => "{$this->ticket->number} · {$this->ticket->status}", 'url' => route('tickets.show', $this->ticket)];
    }
}
