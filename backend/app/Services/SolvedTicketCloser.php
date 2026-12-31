<?php

namespace App\Services;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\Workspace;

/**
 * Closes tickets that have stayed solved for as long as their workspace allows. Until then a
 * customer reply reopens a solved ticket; once closed, a new message starts a new ticket.
 */
class SolvedTicketCloser
{
    public const MAX_DAYS = 90;

    private const CHUNK = 200;

    public function __construct(private readonly TicketStatusService $statuses) {}

    /**
     * @return int How many tickets were closed.
     */
    public function close(): int
    {
        $closed = 0;

        Workspace::query()
            ->whereNotNull('auto_close_after_days')
            ->each(function (Workspace $workspace) use (&$closed) {
                $closed += $this->closeFor($workspace);
            });

        return $closed;
    }

    public function closeFor(Workspace $workspace): int
    {
        if ($workspace->auto_close_after_days === null) {
            return 0;
        }

        $cutoff = now()->subDays($workspace->auto_close_after_days);
        $closed = 0;

        $workspace->tickets()
            ->where('status', TicketStatus::Solved->value)
            ->where('solved_at', '<=', $cutoff)
            ->chunkById(self::CHUNK, function ($tickets) use ($workspace, &$closed) {
                foreach ($tickets as $ticket) {
                    /** @var Ticket $ticket */
                    $ticket->setRelation('workspace', $workspace);
                    // No actor: the history shows the workspace closed it, not a person.
                    $this->statuses->transition($ticket, TicketStatus::Closed);
                    $closed++;
                }
            });

        return $closed;
    }
}
