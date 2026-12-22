<?php

namespace App\Services;

use App\Enums\TicketStatus;
use App\Exceptions\InvalidTicketTransition;
use App\Models\Ticket;

/**
 * The one place a ticket's status changes, so the lifecycle timestamps always agree with it.
 */
class TicketStatusService
{
    public function transition(Ticket $ticket, TicketStatus $next): Ticket
    {
        $current = $ticket->status;

        if ($current === $next) {
            return $ticket;
        }

        if (! $current->canTransitionTo($next)) {
            throw InvalidTicketTransition::between($current, $next);
        }

        $ticket->status = $next;

        match ($next) {
            TicketStatus::Solved => $ticket->solved_at = now(),
            TicketStatus::Closed => $ticket->closed_at = now(),
            // Reopening means the earlier solution did not hold.
            default => $ticket->solved_at = null,
        };

        $ticket->save();

        return $ticket;
    }

    /**
     * A customer writing in means the ball is back with the team.
     */
    public function reopenForCustomerReply(Ticket $ticket): Ticket
    {
        if (in_array($ticket->status, [TicketStatus::Pending, TicketStatus::Solved], true)) {
            return $this->transition($ticket, TicketStatus::Open);
        }

        return $ticket;
    }
}
