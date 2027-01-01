<?php

namespace App\Models;

use App\Enums\WorkspaceRole;
use Database\Factories\WorkspaceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['owner_id', 'name', 'slug', 'plan', 'timezone', 'business_hours', 'auto_close_after_days', 'portal_enabled', 'settings'])]
class Workspace extends Model
{
    /** @use HasFactory<WorkspaceFactory> */
    use HasFactory, SoftDeletes;

    /**
     * Member roles already looked up during this request, keyed by user id.
     *
     * @var array<int, WorkspaceRole|null>
     */
    private array $resolvedRoles = [];

    /**
     * Mirrors the column defaults, so a workspace just created reads the same as one loaded.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'auto_assign' => false,
        'auto_close_after_days' => 7,
        'portal_enabled' => true,
    ];

    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'business_hours' => 'array',
            'auto_assign' => 'boolean',
            'auto_close_after_days' => 'integer',
            'portal_enabled' => 'boolean',
            'ticket_counter' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return HasMany<Customer, $this>
     */
    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    /**
     * @return HasMany<CannedReply, $this>
     */
    public function cannedReplies(): HasMany
    {
        return $this->hasMany(CannedReply::class);
    }

    /**
     * @return HasMany<SlaPolicy, $this>
     */
    public function slaPolicies(): HasMany
    {
        return $this->hasMany(SlaPolicy::class);
    }

    /**
     * @return HasMany<Tag, $this>
     */
    public function tags(): HasMany
    {
        return $this->hasMany(Tag::class);
    }

    /**
     * @return HasMany<Ticket, $this>
     */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'workspace_user')
            ->withPivot('role', 'available')
            ->withTimestamps();
    }

    public function roleOf(User $user): ?WorkspaceRole
    {
        $key = $user->getKey();

        if (! array_key_exists($key, $this->resolvedRoles)) {
            $role = $this->members()->whereKey($key)->value('workspace_user.role');
            $this->resolvedRoles[$key] = $role ? WorkspaceRole::from($role) : null;
        }

        return $this->resolvedRoles[$key];
    }

    public function hasMember(User $user): bool
    {
        return $this->roleOf($user) !== null;
    }

    public function rememberRole(User $user, ?WorkspaceRole $role): void
    {
        $this->resolvedRoles[$user->getKey()] = $role;
    }

    public function forgetRole(User $user): void
    {
        unset($this->resolvedRoles[$user->getKey()]);
    }
}
