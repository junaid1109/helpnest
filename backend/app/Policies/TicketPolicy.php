<?php

namespace App\Policies;

use App\Models\Ticket;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Auth\Access\Response;

/**
 * Every member of a workspace works its tickets, whatever their role.
 */
class TicketPolicy
{
    public function viewAny(User $user, Workspace $workspace): Response
    {
        return $workspace->hasMember($user) ? Response::allow() : Response::denyAsNotFound();
    }

    public function create(User $user, Workspace $workspace): Response
    {
        return $this->viewAny($user, $workspace);
    }

    public function view(User $user, Ticket $ticket): Response
    {
        return $this->viewAny($user, $ticket->workspace);
    }

    public function update(User $user, Ticket $ticket): Response
    {
        return $this->view($user, $ticket);
    }

    /**
     * Deleting hides the whole conversation, so it is kept to owners and admins.
     */
    public function delete(User $user, Ticket $ticket): Response
    {
        $role = $ticket->workspace->roleOf($user);

        if ($role === null) {
            return Response::denyAsNotFound();
        }

        return $role->canManageWorkspace()
            ? Response::allow()
            : Response::deny('Only owners and admins can delete tickets.');
    }
}
