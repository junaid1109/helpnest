<?php

namespace App\Services;

use App\Enums\TicketEvent;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Finds tickets that missed an SLA target and flags each miss once, with an entry in the
 * ticket's history. A ticket is flagged even when the miss is already over, for example a
 * first reply that went out after its due date, so the record stays honest.
 */
class SlaBreachDetector
{
    private const CHUNK = 200;

    public function __construct(private readonly TicketActivityLogger $activity) {}

    /**
     * @return array{first_response: int, resolution: int}
     */
    public function flag(): array
    {
        return [
            'first_response' => $this->flagEach($this->missedFirstResponses(), 'first_response'),
            'resolution' => $this->flagEach($this->missedResolutions(), 'resolution'),
        ];
    }

    /**
     * @return Builder<Ticket>
     */
    private function missedFirstResponses(): Builder
    {
        $now = now();

        return Ticket::query()
            ->whereNull('first_response_breached_at')
            ->whereNotNull('first_response_due_at')
            ->where(fn (Builder $query) => $query
                // Still waiting for a reply and past due, unless nobody will ever reply now.
                ->where(fn (Builder $waiting) => $waiting
                    ->whereNull('first_responded_at')
                    ->where('first_response_due_at', '<=', $now)
                    ->where('status', '!=', TicketStatus::Closed->value))
                // Or the reply came, but late.
                ->orWhereColumn('first_responded_at', '>', 'first_response_due_at'));
    }

    /**
     * @return Builder<Ticket>
     */
    private function missedResolutions(): Builder
    {
        $now = now();

        return Ticket::query()
            ->whereNull('resolution_breached_at')
            ->whereNotNull('resolution_due_at')
            ->where(fn (Builder $query) => $query
                // The clock is running and has passed the due date.
                ->where(fn (Builder $running) => $running
                    ->whereNull('sla_paused_at')
                    ->where('resolution_due_at', '<=', $now))
                // Or it stopped (solved, or waiting on the customer) only after the due date.
                ->orWhereColumn('sla_paused_at', '>', 'resolution_due_at'));
    }

    /**
     * @param  Builder<Ticket>  $query
     * @param  'first_response'|'resolution'  $target
     */
    private function flagEach(Builder $query, string $target): int
    {
        $column = "{$target}_breached_at";
        $flagged = 0;

        $query->chunkById(self::CHUNK, function ($tickets) use ($column, $target, &$flagged) {
            foreach ($tickets as $ticket) {
                DB::transaction(function () use ($ticket, $column, $target) {
                    $ticket->forceFill([$column => now()])->saveQuietly();
                    $this->activity->record($ticket, TicketEvent::SlaBreached, null, [
                        'target' => ['from' => null, 'to' => $target],
                    ]);
                });
                $flagged++;
            }
        });

        return $flagged;
    }
}
