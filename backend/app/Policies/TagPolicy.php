<?php

namespace App\Policies;

use App\Models\Tag;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Auth\Access\Response;

/**
 * Anyone on the team can see, create and apply tags. Renaming or deleting one changes it on
 * every ticket at once, so that is kept to owners and admins.
 */
class TagPolicy
{
    public function viewAny(User $user, Workspace $workspace): Response
    {
        return $workspace->hasMember($user) ? Response::allow() : Response::denyAsNotFound();
    }

    public function create(User $user, Workspace $workspace): Response
    {
        return $this->viewAny($user, $workspace);
    }

    public function update(User $user, Tag $tag): Response
    {
        $role = $tag->workspace->roleOf($user);

        if ($role === null) {
            return Response::denyAsNotFound();
        }

        return $role->canManageWorkspace()
            ? Response::allow()
            : Response::deny('Only owners and admins can rename or delete tags.');
    }

    public function delete(User $user, Tag $tag): Response
    {
        return $this->update($user, $tag);
    }
}
