<?php

namespace App\Services;

use App\Enums\TicketChannel;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TicketService
{
    /**
     * @param  array{subject: string, priority?: string, channel?: string, assignee_id?: int|null, customer_id?: int, customer?: array{email: string, name?: string|null}}  $data
     */
    public function create(Workspace $workspace, User $author, array $data): Ticket
    {
        return DB::transaction(function () use ($workspace, $author, $data) {
            $customer = isset($data['customer_id'])
                ? $workspace->customers()->findOrFail($data['customer_id'])
                : Customer::findOrCreateForWorkspace(
                    $workspace,
                    $data['customer']['email'],
                    array_filter(['name' => $data['customer']['name'] ?? null]),
                );

            $ticket = $workspace->tickets()->create([
                'customer_id' => $customer->id,
                'subject' => $data['subject'],
                'priority' => $data['priority'] ?? TicketPriority::Normal->value,
                'channel' => $data['channel'] ?? TicketChannel::Web->value,
                'assignee_id' => $data['assignee_id'] ?? null,
                'created_by' => $author->id,
            ]);

            $customer->forceFill(['last_contacted_at' => now()])->save();

            return $ticket->load(['customer', 'assignee']);
        });
    }

    /**
     * Edit the details of a ticket. Status and assignment have their own flows.
     *
     * @param  array{subject?: string, priority?: string, channel?: string, customer_id?: int}  $data
     */
    public function update(Ticket $ticket, array $data): Ticket
    {
        $ticket->fill($data)->save();

        return $ticket;
    }

    /**
     * Hand the ticket to a member of its workspace, or pass null to unassign it.
     */
    public function assign(Ticket $ticket, ?User $assignee): Ticket
    {
        if ($assignee !== null && ! $ticket->workspace->hasMember($assignee)) {
            throw ValidationException::withMessages([
                'assignee_id' => 'The assignee must be a member of this workspace.',
            ]);
        }

        $ticket->assignee_id = $assignee?->id;

        if ($ticket->isDirty('assignee_id')) {
            $ticket->save();
        }

        return $ticket->setRelation('assignee', $assignee);
    }

    /**
     * @param  array{status?: list<string>, priority?: list<string>, assignee?: string, customer?: int, q?: string|null, sort?: string, per_page?: int}  $filters
     * @return LengthAwarePaginator<int, Ticket>
     */
    public function list(Workspace $workspace, User $viewer, array $filters): LengthAwarePaginator
    {
        $query = $workspace->tickets()->with(['customer', 'assignee']);

        if (! empty($filters['status'])) {
            $statuses = collect($filters['status'])
                ->flatMap(fn (string $status) => $status === 'active'
                    ? array_column(TicketStatus::active(), 'value')
                    : [$status])
                ->unique()
                ->all();

            $query->whereIn('status', $statuses);
        }

        if (! empty($filters['priority'])) {
            $query->whereIn('priority', $filters['priority']);
        }

        match ($filters['assignee'] ?? null) {
            null => null,
            'none' => $query->unassigned(),
            'me' => $query->assignedTo($viewer),
            default => $query->assignedTo((int) $filters['assignee']),
        };

        if (isset($filters['customer'])) {
            $query->where('customer_id', $filters['customer']);
        }

        if (filled($filters['q'] ?? null)) {
            $this->search($query, trim($filters['q']));
        }

        match ($filters['sort'] ?? 'urgency') {
            'newest' => $query->latest()->orderByDesc('id'),
            'oldest' => $query->oldest()->orderBy('id'),
            'updated' => $query->latest('updated_at')->orderByDesc('id'),
            default => $query->byUrgency(),
        };

        return $query->paginate($filters['per_page'] ?? 25)->withQueryString();
    }

    /**
     * Quick filter on subject or ticket number ("42" or "#42"). Full text search comes later.
     *
     * @param  Builder<Ticket>|HasMany<Ticket, Workspace>  $query
     */
    private function search($query, string $term): void
    {
        $number = ltrim($term, '#');
        $like = '%'.mb_strtolower($term).'%';

        $query->where(function (Builder $query) use ($number, $like) {
            $query->whereRaw('lower(subject) like ?', [$like]);

            if (ctype_digit($number)) {
                $query->orWhere('number', (int) $number);
            }
        });
    }
}
