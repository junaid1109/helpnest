<?php

namespace App\Models;

use App\Enums\TicketPriority;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How quickly a workspace promises to answer and solve tickets of one priority.
 */
#[Fillable(['workspace_id', 'priority', 'first_response_minutes', 'resolution_minutes'])]
class SlaPolicy extends Model
{
    /**
     * Targets used until a workspace sets its own, in minutes: [first response, resolution].
     *
     * @var array<string, array{0: int, 1: int}>
     */
    public const DEFAULTS = [
        'urgent' => [60, 4 * 60],
        'high' => [4 * 60, 24 * 60],
        'normal' => [8 * 60, 3 * 24 * 60],
        'low' => [24 * 60, 7 * 24 * 60],
    ];

    /** The longest target allowed, so a typo cannot hide a ticket for years. */
    public const MAX_MINUTES = 90 * 24 * 60;

    protected function casts(): array
    {
        return [
            'priority' => TicketPriority::class,
            'first_response_minutes' => 'integer',
            'resolution_minutes' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}
