<?php

namespace App\Policies;

use App\Models\CannedReply;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Auth\Access\Response;

/**
 * Canned replies are shared by the team. Anyone can use or add one; changing or deleting
 * one is for the person who wrote it, or an owner or admin.
 */
class CannedReplyPolicy
{
    public function viewAny(User $user, Workspace $workspace): Response
    {
        return $workspace->hasMember($user) ? Response::allow() : Response::denyAsNotFound();
    }

    public function create(User $user, Workspace $workspace): Response
    {
        return $this->viewAny($user, $workspace);
    }

    public function view(User $user, CannedReply $reply): Response
    {
        return $this->viewAny($user, $reply->workspace);
    }

    public function update(User $user, CannedReply $reply): Response
    {
        $role = $reply->workspace->roleOf($user);

        if ($role === null) {
            return Response::denyAsNotFound();
        }

        return $reply->created_by === $user->id || $role->canManageWorkspace()
            ? Response::allow()
            : Response::deny('Only the person who wrote this reply, or an owner or admin, can change it.');
    }

    public function delete(User $user, CannedReply $reply): Response
    {
        return $this->update($user, $reply);
    }
}
