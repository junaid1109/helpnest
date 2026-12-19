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
}
