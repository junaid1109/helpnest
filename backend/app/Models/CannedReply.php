<?php

namespace App\Models;

use Database\Factories\CannedReplyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A saved answer the team reuses. Its body may hold placeholders such as {{customer.first_name}},
 * filled in for a ticket by CannedReplyRenderer.
 */
#[Fillable(['workspace_id', 'created_by', 'title', 'shortcut', 'body'])]
class CannedReply extends Model
{
    /** @use HasFactory<CannedReplyFactory> */
    use HasFactory;

    protected $attributes = [
        'times_used' => 0,
    ];

    protected function casts(): array
    {
        return [
            'times_used' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
