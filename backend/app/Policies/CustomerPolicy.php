<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Auth\Access\Response;

/**
 * Everyone on the team works with customers, so every member can see and correct their details.
 */
class CustomerPolicy
{
    public function viewAny(User $user, Workspace $workspace): Response
    {
        return $workspace->hasMember($user) ? Response::allow() : Response::denyAsNotFound();
    }

    public function view(User $user, Customer $customer): Response
    {
        return $this->viewAny($user, $customer->workspace);
    }

    public function update(User $user, Customer $customer): Response
    {
        return $this->view($user, $customer);
    }
}
