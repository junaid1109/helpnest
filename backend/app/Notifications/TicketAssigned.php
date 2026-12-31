<?php

namespace App\Notifications;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Tells a member that a ticket is now theirs.
 */
class TicketAssigned extends Notification
{
    use Queueable;

    public function __construct(
        public readonly Ticket $ticket,
        public readonly ?User $actor = null,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function databaseType(object $notifiable): string
    {
        return 'ticket.assigned';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            ...TicketSummary::of($this->ticket),
            'actor' => $this->actor?->name,
            'message' => $this->actor
                ? "{$this->actor->name} assigned {$this->ticket->reference} to you"
                : "{$this->ticket->reference} was assigned to you",
        ];
    }
}
