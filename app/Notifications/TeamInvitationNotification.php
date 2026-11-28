<?php

namespace App\Notifications;

use App\Models\OrganizationInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TeamInvitationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public OrganizationInvitation $invitation, public string $plainTextToken) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = route('invitations.show', $this->plainTextToken);

        return (new MailMessage)
            ->subject("Invitation to {$this->invitation->organization->name} on Flowdesk")
            ->line("You were invited to join {$this->invitation->organization->name} as a {$this->invitation->role}.")
            ->action('Accept invitation', $url)
            ->line('This invitation expires in seven days.');
    }
}
