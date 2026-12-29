<?php

namespace App\Models;

use App\Support\TicketSearchText;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A person who contacts a workspace for support. Customers never sign in; they belong
 * to exactly one workspace and are identified there by their email address.
 */
#[Fillable(['workspace_id', 'name', 'email', 'phone', 'company', 'timezone', 'metadata', 'last_contacted_at'])]
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        // Tickets are found by their customer's name and email too.
        static::saved(function (Customer $customer) {
            if (! $customer->wasRecentlyCreated && $customer->wasChanged(['name', 'email'])) {
                $customer->tickets()->pluck('id')->each(fn (int $id) => TicketSearchText::refresh($id));
            }
        });
    }

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'last_contacted_at' => 'datetime',
        ];
    }

    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    /**
     * Find the workspace's customer with this email, or create one. Used when a message
     * arrives from someone who may or may not have written before.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function findOrCreateForWorkspace(Workspace|int $workspace, string $email, array $attributes = []): self
    {
        $workspaceId = $workspace instanceof Workspace ? $workspace->getKey() : $workspace;
        $email = static::normalizeEmail($email);

        return static::firstOrCreate(
            ['workspace_id' => $workspaceId, 'email' => $email],
            $attributes + ['name' => static::nameFromEmail($email)],
        );
    }

    /**
     * "sara.ahmed@example.com" becomes "Sara Ahmed".
     */
    public static function nameFromEmail(string $email): string
    {
        $local = str($email)->before('@')->replace(['.', '_', '-', '+'], ' ')->squish();

        return $local->isEmpty() ? $email : $local->title()->value();
    }

    /**
     * @return Attribute<string, string>
     */
    protected function email(): Attribute
    {
        return Attribute::set(fn (string $value) => static::normalizeEmail($value));
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * @return HasMany<Ticket, $this>
     */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    /**
     * Tickets the team still has to work on.
     *
     * @return HasMany<Ticket, $this>
     */
    public function openTickets(): HasMany
    {
        return $this->tickets()->active();
    }

    /**
     * Match on name, email or company.
     *
     * @param  Builder<Customer>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);

        if ($term === '') {
            return;
        }

        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($term)).'%';

        $query->where(function (Builder $query) use ($like) {
            $query->whereRaw('lower(name) like ?', [$like])
                ->orWhere('email', 'like', $like)
                ->orWhereRaw('lower(company) like ?', [$like]);
        });
    }
}
