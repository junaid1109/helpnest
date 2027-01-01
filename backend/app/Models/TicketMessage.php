<?php

namespace App\Models;

use App\Enums\MessageType;
use App\Support\TicketSearchText;
use Database\Factories\TicketMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['ticket_id', 'type', 'user_id', 'customer_id', 'body', 'email_message_id'])]
class TicketMessage extends Model
{
    /** @use HasFactory<TicketMessageFactory> */
    use HasFactory;

    protected $attributes = [
        'type' => 'reply',
    ];

    protected static function booted(): void
    {
        $refresh = fn (TicketMessage $message) => TicketSearchText::refresh($message->ticket_id);

        static::saved($refresh);
        static::deleted($refresh);

        // Database rows cascade, but files on disk do not, so remove them one by one.
        static::deleting(fn (TicketMessage $message) => $message->attachments()->get()->each->delete());
    }

    protected function casts(): array
    {
        return [
            'type' => MessageType::class,
        ];
    }

    /**
     * @return BelongsTo<Ticket, $this>
     */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    /**
     * @return HasMany<MessageAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(MessageAttachment::class);
    }

    /**
     * The team member who wrote it, when it came from the team.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function isNote(): bool
    {
        return $this->type === MessageType::Note;
    }

    public function isFromCustomer(): bool
    {
        return $this->customer_id !== null;
    }

    /**
     * What the customer can see: replies only, never internal notes.
     *
     * @param  Builder<TicketMessage>  $query
     */
    public function scopePublic(Builder $query): void
    {
        $query->where('type', MessageType::Reply->value);
    }

    /**
     * @param  Builder<TicketMessage>  $query
     */
    public function scopeChronological(Builder $query): void
    {
        $query->orderBy('created_at')->orderBy('id');
    }
}
