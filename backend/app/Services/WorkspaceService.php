<?php

namespace App\Services;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WorkspaceService
{
    /**
     * Create a workspace and make the given user its owner.
     *
     * @param  array{name: string, slug?: string|null, timezone?: string|null}  $attributes
     */
    public function create(User $owner, array $attributes): Workspace
    {
        return DB::transaction(function () use ($owner, $attributes) {
            $workspace = Workspace::create([
                'owner_id' => $owner->id,
                'name' => $attributes['name'],
                'slug' => $this->uniqueSlug($attributes['slug'] ?? $attributes['name']),
                'timezone' => $attributes['timezone'] ?? 'UTC',
            ]);

            $workspace->members()->attach($owner->id, ['role' => WorkspaceRole::Owner->value]);
            $workspace->rememberRole($owner, WorkspaceRole::Owner);

            return $workspace;
        });
    }

    /**
     * @param  array{name?: string, timezone?: string, settings?: array<string, mixed>}  $attributes
     */
    public function update(Workspace $workspace, array $attributes): Workspace
    {
        $workspace->fill($attributes)->save();

        return $workspace->refresh();
    }

    public function changeRole(Workspace $workspace, User $member, WorkspaceRole $role): void
    {
        $this->guardOwner($workspace, $member);

        $workspace->members()->updateExistingPivot($member->id, ['role' => $role->value]);
        $workspace->rememberRole($member, $role);
    }

    public function removeMember(Workspace $workspace, User $member): void
    {
        $this->guardOwner($workspace, $member);

        DB::transaction(function () use ($workspace, $member) {
            $workspace->members()->detach($member->id);

            // Their open work goes back to the queue instead of waiting on someone who left.
            $workspace->tickets()->assignedTo($member)->update(['assignee_id' => null]);
        });

        $workspace->rememberRole($member, null);
    }

    /**
     * Hand the workspace over to another member. The previous owner stays on as an admin.
     */
    public function transferOwnership(Workspace $workspace, User $newOwner): Workspace
    {
        return DB::transaction(function () use ($workspace, $newOwner) {
            // Lock the row so two transfers can't race each other.
            $locked = Workspace::whereKey($workspace->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->owner_id === $newOwner->id) {
                throw ValidationException::withMessages([
                    'user_id' => 'This person already owns the workspace.',
                ]);
            }

            if (! $locked->members()->whereKey($newOwner->id)->exists()) {
                throw ValidationException::withMessages([
                    'user_id' => 'The new owner must already be a member of this workspace.',
                ]);
            }

            $previousOwner = $locked->owner;

            $locked->members()->updateExistingPivot($previousOwner->id, ['role' => WorkspaceRole::Admin->value]);
            $locked->members()->updateExistingPivot($newOwner->id, ['role' => WorkspaceRole::Owner->value]);
            $locked->forceFill(['owner_id' => $newOwner->id])->save();

            foreach ([$workspace, $locked] as $model) {
                $model->owner_id = $newOwner->id;
                $model->unsetRelation('owner');
                $model->rememberRole($previousOwner, WorkspaceRole::Admin);
                $model->rememberRole($newOwner, WorkspaceRole::Owner);
            }

            return $locked;
        });
    }

    public function uniqueSlug(string $value): string
    {
        $base = Str::slug($value) ?: 'workspace';
        $slug = $base;
        $suffix = 2;

        while (Workspace::withTrashed()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }

    private function guardOwner(Workspace $workspace, User $member): void
    {
        if ($workspace->owner_id === $member->id) {
            throw ValidationException::withMessages([
                'member' => 'The workspace owner cannot be changed or removed here.',
            ]);
        }
    }
}
