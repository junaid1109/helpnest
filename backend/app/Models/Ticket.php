<?php

namespace App\Models;

use App\Enums\TicketChannel;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Support\TicketSearchText;
use Database\Factories\TicketFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

#[Fillable(['workspace_id', 'customer_id', 'subject', 'status', 'priority', 'channel', 'assignee_id', 'created_by'])]
class Ticket extends Model
{
    /** @use HasFactory<TicketFactory> */
    use HasFactory, SoftDeletes;

    protected $attributes = [
        'status' => 'open',
        'priority' => 'normal',
        'priority_weight' => 2,
        'channel' => 'web',
        'sla_paused_seconds' => 0,
    ];

    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'status' => TicketStatus::class,
            'priority' => TicketPriority::class,
            'channel' => TicketChannel::class,
            'first_responded_at' => 'datetime',
            'first_response_due_at' => 'datetime',
            'first_response_breached_at' => 'datetime',
            'resolution_due_at' => 'datetime',
            'resolution_breached_at' => 'datetime',
            'sla_paused_at' => 'datetime',
            'sla_paused_seconds' => 'integer',
            'solved_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Ticket $ticket) {
            $ticket->number ??= static::nextNumberFor($ticket->workspace_id);
        });

        static::saved(function (Ticket $ticket) {
            if ($ticket->wasRecentlyCreated || $ticket->wasChanged(['subject', 'customer_id'])) {
                TicketSearchText::refresh($ticket->id);
            }
        });

        static::saving(function (Ticket $ticket) {
            $ticket->priority_weight = $ticket->priority->weight();

            if ($ticket->customer_id !== null && $ticket->isDirty(['customer_id', 'workspace_id'])) {
                $customerWorkspace = Customer::whereKey($ticket->customer_id)->value('workspace_id');

                if ($customerWorkspace !== $ticket->workspace_id) {
                    throw new InvalidArgumentException('A ticket can only belong to a customer of the same workspace.');
                }
            }
        });
    }

    /**
     * Hand out the next ticket number for a workspace. Numbers start at 1, are never reused,
     * and stay unique under concurrent inserts because the counter row is locked by the update.
     */
    public static function nextNumberFor(int $workspaceId): int
    {
        return DB::transaction(function () use ($workspaceId) {
            Workspace::withTrashed()->whereKey($workspaceId)->increment('ticket_counter');

            return (int) Workspace::withTrashed()->whereKey($workspaceId)->value('ticket_counter');
        });
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * The customer who asked for help.
     *
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * The conversation: public replies and internal notes, oldest first.
     *
     * @return HasMany<TicketMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(TicketMessage::class)->chronological();
    }

    /**
     * Every file attached to the ticket's messages. Also scopes attachment URLs to their ticket.
     *
     * @return HasManyThrough<MessageAttachment, TicketMessage, $this>
     */
    public function attachments(): HasManyThrough
    {
        return $this->hasManyThrough(MessageAttachment::class, TicketMessage::class);
    }

    /**
     * @return BelongsToMany<Tag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class)->withPivot('created_at');
    }

    /**
     * Who changed what and when, oldest first.
     *
     * @return HasMany<TicketActivity, $this>
     */
    public function activities(): HasMany
    {
        return $this->hasMany(TicketActivity::class)->orderBy('created_at')->orderBy('id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * The number people quote in conversation, such as "#42".
     *
     * @return Attribute<string, never>
     */
    protected function reference(): Attribute
    {
        return Attribute::get(fn () => '#'.$this->number);
    }

    public function isActive(): bool
    {
        return $this->status->isActive();
    }

    /**
     * @param  Builder<Ticket>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereIn('status', TicketStatus::active());
    }

    /**
     * @param  Builder<Ticket>  $query
     */
    public function scopeUnassigned(Builder $query): void
    {
        $query->whereNull('assignee_id');
    }

    /**
     * @param  Builder<Ticket>  $query
     */
    public function scopeAssignedTo(Builder $query, User|int $user): void
    {
        $query->where('assignee_id', $user instanceof User ? $user->getKey() : $user);
    }

    /**
     * Most pressing first, then oldest first, the order an inbox works through.
     *
     * @param  Builder<Ticket>  $query
     */
    public function scopeByUrgency(Builder $query): void
    {
        $query->orderByDesc('priority_weight')->orderBy('created_at')->orderBy('id');
    }
}
