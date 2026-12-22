<?php

namespace App\Models;

use App\Enums\TicketEvent;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One entry in a ticket's history. Entries are written once and never edited.
 */
#[Fillable(['ticket_id', 'user_id', 'event', 'changes', 'created_at'])]
class TicketActivity extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'event' => TicketEvent::class,
            'changes' => 'array',
            'created_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
