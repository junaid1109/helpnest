<?php

namespace App\Services;

use App\Enums\MessageType;
use App\Enums\TicketChannel;
use App\Enums\TicketEvent;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Customer;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TicketService
{
    public function __construct(
        private readonly TicketActivityLogger $activity,
        private readonly TicketSearch $search,
        private readonly TicketSla $sla,
        private readonly RoundRobinAssigner $roundRobin,
        private readonly TicketNotifier $notifier,
    ) {}

    /**
     * @param  array{subject: string, priority?: string, channel?: string, assignee_id?: int|null, customer_id?: int, customer?: array{email: string, name?: string|null}}  $data
     */
    public function create(Workspace $workspace, ?User $author, array $data): Ticket
    {
        return DB::transaction(function () use ($workspace, $author, $data) {
            $customer = isset($data['customer_id'])
                ? $workspace->customers()->findOrFail($data['customer_id'])
                : Customer::findOrCreateForWorkspace(
                    $workspace,
                    $data['customer']['email'],
                    array_filter(['name' => $data['customer']['name'] ?? null]),
                );

            $assigneeId = $data['assignee_id'] ?? null;
            // Nobody picked an assignee: let the workspace's round robin choose, if it is on.
            $autoAssigned = $assigneeId === null && $workspace->auto_assign;

            if ($autoAssigned) {
                $assigneeId = $this->roundRobin->next($workspace)?->id;
            }

            $ticket = $workspace->tickets()->create([
                'customer_id' => $customer->id,
                'subject' => $data['subject'],
                'priority' => $data['priority'] ?? TicketPriority::Normal->value,
                'channel' => $data['channel'] ?? TicketChannel::Web->value,
                'assignee_id' => $assigneeId,
                // No author when the ticket came from outside, for example by email.
                'created_by' => $author?->id,
            ]);

            $ticket->setRelation('workspace', $workspace);
            $this->sla->start($ticket)->save();

            $customer->forceFill(['last_contacted_at' => now()])->save();

            $this->activity->record($ticket, TicketEvent::Created, $author);

            if ($ticket->assignee_id !== null) {
                // An automatic assignment has no person behind it, so the history shows no actor.
                $this->activity->record($ticket, TicketEvent::Assigned, $autoAssigned ? null : $author, [
                    'assignee' => ['from' => null, 'to' => $ticket->assignee?->name],
                ]);
                $this->notifier->assigned($ticket->setRelation('workspace', $workspace), $ticket->assignee, $autoAssigned ? null : $author);
            }

            return $ticket->load(['customer', 'assignee']);
        });
    }

    /**
     * Open a ticket on a customer's behalf, with their words as its first message. Used when the
     * customer reaches the workspace from outside, by email or through the portal.
     */
    public function openFromCustomer(
        Workspace $workspace,
        string $email,
        ?string $name,
        string $subject,
        string $body,
        TicketChannel $channel,
        ?string $emailMessageId = null,
    ): Ticket {
        return DB::transaction(function () use ($workspace, $email, $name, $subject, $body, $channel, $emailMessageId) {
            $ticket = $this->create($workspace, null, [
                'subject' => $subject,
                'channel' => $channel->value,
                'customer' => ['email' => $email, 'name' => $name],
            ]);

            $ticket->messages()->create([
                'type' => MessageType::Reply,
                'customer_id' => $ticket->customer_id,
                'body' => $body,
                'email_message_id' => $emailMessageId,
            ]);

            return $ticket;
        });
    }

    /**
     * Edit the details of a ticket. Status and assignment have their own flows.
     *
     * @param  array{subject?: string, priority?: string, channel?: string, customer_id?: int}  $data
     */
    public function update(Ticket $ticket, array $data, ?User $actor = null): Ticket
    {
        return DB::transaction(function () use ($ticket, $data, $actor) {
            $before = $this->activity->snapshot($ticket);
            $ticket->fill($data);

            if ($ticket->isDirty('priority')) {
                $this->sla->clearBreachesNoLongerDue($this->sla->calculate($ticket));
            }

            $ticket->save();

            if ($changes = $this->activity->diff($before, $ticket)) {
                $this->activity->record($ticket, TicketEvent::Updated, $actor, $changes);
            }

            return $ticket;
        });
    }

    /**
     * Give the ticket exactly these tags, creating any the workspace does not have yet.
     *
     * @param  list<string>  $names  Already normalised.
     */
    public function syncTags(Ticket $ticket, array $names, ?User $actor = null): Ticket
    {
        return DB::transaction(function () use ($ticket, $names, $actor) {
            $before = $ticket->tags()->orderBy('name')->pluck('name')->all();

            $ids = collect($names)
                ->map(fn (string $name) => Tag::firstOrCreate(['workspace_id' => $ticket->workspace_id, 'name' => $name])->id)
                ->all();

            $ticket->tags()->sync($ids);

            $after = $ticket->tags()->orderBy('name')->pluck('name')->all();

            if ($before !== $after) {
                $ticket->touch();
                $this->activity->record($ticket, TicketEvent::Updated, $actor, [
                    'tags' => ['from' => $before, 'to' => $after],
                ]);
            }

            return $ticket->unsetRelation('tags');
        });
    }

    /**
     * Hand the ticket to a member of its workspace, or pass null to unassign it.
     */
    public function assign(Ticket $ticket, ?User $assignee, ?User $actor = null): Ticket
    {
        if ($assignee !== null && ! $ticket->workspace->hasMember($assignee)) {
            throw ValidationException::withMessages([
                'assignee_id' => 'The assignee must be a member of this workspace.',
            ]);
        }

        $previous = $ticket->assignee_id === null ? null : User::whereKey($ticket->assignee_id)->value('name');
        $ticket->assignee_id = $assignee?->id;

        if ($ticket->isDirty('assignee_id')) {
            DB::transaction(function () use ($ticket, $assignee, $actor, $previous) {
                $ticket->save();
                $this->activity->record(
                    $ticket,
                    $assignee ? TicketEvent::Assigned : TicketEvent::Unassigned,
                    $actor,
                    ['assignee' => ['from' => $previous, 'to' => $assignee?->name]],
                );

                if ($assignee !== null) {
                    $this->notifier->assigned($ticket, $assignee, $actor);
                }
            });
        }

        return $ticket->setRelation('assignee', $assignee);
    }

    /**
     * @param  array{status?: list<string>, priority?: list<string>, assignee?: string, customer?: int, q?: string|null, sort?: string, per_page?: int}  $filters
     * @return LengthAwarePaginator<int, Ticket>
     */
    public function list(Workspace $workspace, User $viewer, array $filters): LengthAwarePaginator
    {
        $query = $workspace->tickets()->with(['customer', 'assignee', 'tags']);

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

        if (filled($filters['tag'] ?? null)) {
            $query->whereHas('tags', fn ($tags) => $tags->where('name', Tag::normalize($filters['tag'])));
        }

        if (filled($filters['q'] ?? null)) {
            $this->search->apply($query, $filters['q']);
        }

        match ($filters['sort'] ?? 'urgency') {
            'newest' => $query->latest()->orderByDesc('id'),
            'oldest' => $query->oldest()->orderBy('id'),
            'updated' => $query->latest('updated_at')->orderByDesc('id'),
            default => $query->byUrgency(),
        };

        return $query->paginate($filters['per_page'] ?? 25)->withQueryString();
    }
}
