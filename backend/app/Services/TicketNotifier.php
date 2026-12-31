<?php

namespace App\Services;

use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Notifications\CustomerReplied;
use App\Notifications\TicketAssigned;

/**
 * Decides who hears about what happens on a ticket. Nobody is told about their own actions.
 */
class TicketNotifier
{
    public function assigned(Ticket $ticket, User $assignee, ?User $actor): void
    {
        if ($actor !== null && $actor->is($assignee)) {
            return;
        }

        $assignee->notify(new TicketAssigned($ticket, $actor));
    }

    public function customerReplied(Ticket $ticket, TicketMessage $message): void
    {
        $assignee = $ticket->assignee_id === null ? null : User::find($ticket->assignee_id);

        $assignee?->notify(new CustomerReplied($ticket, $message));
    }
}
