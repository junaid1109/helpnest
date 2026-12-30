<?php

namespace App\Services;

use App\Enums\TicketEvent;
use App\Enums\TicketStatus;
use App\Exceptions\InvalidTicketTransition;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The one place a ticket's status changes, so the lifecycle timestamps always agree with it.
 */
class TicketStatusService
{
    public function __construct(
        private readonly TicketActivityLogger $activity,
        private readonly TicketSla $sla,
    ) {}

    public function transition(Ticket $ticket, TicketStatus $next, ?User $actor = null): Ticket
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

        $this->sla->statusChanged($ticket, $current, $next);

        DB::transaction(function () use ($ticket, $current, $next, $actor) {
            $ticket->save();
            $this->activity->record($ticket, TicketEvent::StatusChanged, $actor, [
                'status' => ['from' => $current->value, 'to' => $next->value],
            ]);
        });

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
