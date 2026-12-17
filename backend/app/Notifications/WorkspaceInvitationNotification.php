<?php

namespace App\Notifications;

use App\Models\WorkspaceInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WorkspaceInvitationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly WorkspaceInvitation $invitation,
        public readonly string $token,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function acceptUrl(): string
    {
        return rtrim((string) config('app.frontend_url'), '/').'/invitations/'.$this->token;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $workspace = $this->invitation->workspace;
        $inviter = $this->invitation->inviter?->name ?? 'A teammate';

        return (new MailMessage)
            ->subject("Join {$workspace->name} on HelpNest")
            ->greeting('Hello!')
            ->line("{$inviter} invited you to join {$workspace->name} as {$this->invitation->role->label()}.")
            ->action('Accept invitation', $this->acceptUrl())
            ->line('This invitation expires on '.$this->invitation->expires_at->toFormattedDayDateString().'.')
            ->line('If you were not expecting this email, you can ignore it.');
    }
}
