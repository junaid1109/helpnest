<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Auth\Access\Response;

class WorkspacePolicy
{
    public function view(User $user, Workspace $workspace): Response
    {
        return $workspace->hasMember($user)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function update(User $user, Workspace $workspace): Response
    {
        $role = $workspace->roleOf($user);

        if ($role === null) {
            return Response::denyAsNotFound();
        }

        return $role->canManageWorkspace()
            ? Response::allow()
            : Response::deny('Only owners and admins can manage this workspace.');
    }

    public function manageMembers(User $user, Workspace $workspace): Response
    {
        return $this->update($user, $workspace);
    }

    public function delete(User $user, Workspace $workspace): Response
    {
        if (! $workspace->hasMember($user)) {
            return Response::denyAsNotFound();
        }

        return $workspace->owner_id === $user->id
            ? Response::allow()
            : Response::deny('Only the owner can delete this workspace.');
    }

    public function transferOwnership(User $user, Workspace $workspace): Response
    {
        if (! $workspace->hasMember($user)) {
            return Response::denyAsNotFound();
        }

        return $workspace->owner_id === $user->id
            ? Response::allow()
            : Response::deny('Only the owner can transfer ownership of this workspace.');
    }
}
