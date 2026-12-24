<?php

namespace App\Services;

use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Runs one action over many tickets. Each ticket goes through the same service as a single
 * change, so the state machine and the activity log apply, and a ticket that cannot take the
 * change is skipped with a reason instead of failing the whole batch.
 */
class BulkTicketService
{
    public function __construct(
        private readonly TicketService $tickets,
        private readonly TicketStatusService $statuses,
    ) {}

    /**
     * @param  list<int>  $numbers
     * @param  array{action: string, assignee_id?: int|null, status?: string}  $input
     * @return array{updated: list<int>, skipped: list<array{number: int, reason: string}>}
     */
    public function run(Workspace $workspace, User $actor, array $numbers, array $input): array
    {
        $found = $workspace->tickets()->whereIn('number', $numbers)->get()
            ->each(fn (Ticket $ticket) => $ticket->setRelation('workspace', $workspace))
            ->keyBy('number');
        $assignee = isset($input['assignee_id']) ? User::find($input['assignee_id']) : null;

        $updated = [];
        $skipped = [];

        foreach ($numbers as $number) {
            $ticket = $found->get($number);

            if ($ticket === null) {
                $skipped[] = ['number' => $number, 'reason' => 'Ticket not found.'];

                continue;
            }

            try {
                DB::transaction(fn () => match ($input['action']) {
                    'assign' => $this->tickets->assign($ticket, $assignee, $actor),
                    'status' => $this->statuses->transition($ticket, TicketStatus::from($input['status']), $actor),
                    'close' => $this->close($ticket, $actor),
                });

                $updated[] = $number;
            } catch (ValidationException $e) {
                $skipped[] = ['number' => $number, 'reason' => collect($e->errors())->flatten()->first()];
            }
        }

        return ['updated' => $updated, 'skipped' => $skipped];
    }

    /**
     * Closing from the inbox means "this is done": active tickets are solved first, then closed.
     */
    private function close(Ticket $ticket, User $actor): void
    {
        if ($ticket->status === TicketStatus::Closed) {
            return;
        }

        if ($ticket->status->isActive()) {
            $this->statuses->transition($ticket, TicketStatus::Solved, $actor);
        }

        $this->statuses->transition($ticket, TicketStatus::Closed, $actor);
    }
}
