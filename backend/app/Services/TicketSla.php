<?php

namespace App\Services;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Support\BusinessHours;
use Carbon\CarbonInterface;

/**
 * Works out when a ticket is due under its workspace's SLA targets.
 *
 * Targets count working time only, as set by the workspace's business hours.
 *
 * The first response clock runs from when the ticket was opened and never stops. The resolution
 * clock stops while the ticket is pending, on hold or solved, because the team is waiting on
 * someone else, and the time it spent stopped is added to the resolution due date.
 *
 * These methods only set attributes; the caller saves the ticket.
 */
class TicketSla
{
    public function __construct(private readonly SlaPolicies $policies) {}

    /**
     * Statuses during which the resolution clock does not run.
     */
    public static function pausesResolution(TicketStatus $status): bool
    {
        return in_array($status, [TicketStatus::Pending, TicketStatus::OnHold, TicketStatus::Solved], true);
    }

    /**
     * Set the due dates of a ticket that was just opened.
     */
    public function start(Ticket $ticket): Ticket
    {
        $ticket->sla_paused_seconds = 0;
        $ticket->sla_paused_at = self::pausesResolution($ticket->status) ? $this->openedAt($ticket) : null;

        return $this->calculate($ticket);
    }

    /**
     * Work the due dates out again, for example after the priority changed. A first response
     * that already happened keeps the due date it was measured against.
     */
    public function calculate(Ticket $ticket): Ticket
    {
        $targets = $this->policies->for($ticket->workspace, $ticket->priority);
        $hours = BusinessHours::forWorkspace($ticket->workspace);
        $openedAt = $this->openedAt($ticket);

        if ($ticket->first_responded_at === null) {
            $ticket->first_response_due_at = $this->due($hours, $openedAt, $targets['first_response_minutes']);
        }

        // Time spent stopped is working time too, so it pushes the due date out by that much work.
        $ticket->resolution_due_at = $this->due(
            $hours,
            $openedAt,
            $targets['resolution_minutes'],
            $ticket->sla_paused_seconds,
        );

        return $ticket;
    }

    /**
     * After a change of target, such as a lower priority, drop a breach flag whose new due
     * date has not passed yet. A miss that still stands keeps its flag.
     */
    public function clearBreachesNoLongerDue(Ticket $ticket): Ticket
    {
        $now = now();

        if ($ticket->first_responded_at === null
            && ($ticket->first_response_due_at === null || $ticket->first_response_due_at->isAfter($now))) {
            $ticket->first_response_breached_at = null;
        }

        $stoppedAt = $ticket->sla_paused_at ?? $now;

        if ($ticket->resolution_due_at === null || $ticket->resolution_due_at->isAfter($stoppedAt)) {
            $ticket->resolution_breached_at = null;
        }

        return $ticket;
    }

    /**
     * Stop or restart the resolution clock when the status changes.
     */
    public function statusChanged(Ticket $ticket, TicketStatus $from, TicketStatus $to): Ticket
    {
        if ($to === TicketStatus::Closed) {
            // A closed ticket is finished; its clock stays wherever it stopped.
            return $ticket;
        }

        $wasPaused = $ticket->sla_paused_at !== null;
        $pauses = self::pausesResolution($to);

        if ($pauses && ! $wasPaused) {
            $ticket->sla_paused_at = now();
        }

        if (! $pauses && $wasPaused) {
            $ticket->sla_paused_seconds += BusinessHours::forWorkspace($ticket->workspace)
                ->secondsBetween($ticket->sla_paused_at, now());
            $ticket->sla_paused_at = null;

            return $this->calculate($ticket);
        }

        return $ticket;
    }

    private function openedAt(Ticket $ticket): CarbonInterface
    {
        return $ticket->created_at?->copy() ?? now();
    }

    private function due(BusinessHours $hours, CarbonInterface $from, ?int $minutes, int $extraSeconds = 0): ?CarbonInterface
    {
        return $minutes === null ? null : $hours->addSeconds($from, $minutes * 60 + $extraSeconds);
    }
}
