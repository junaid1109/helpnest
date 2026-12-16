<?php

namespace App\Support;

use App\Enums\WorkspaceRole;
use App\Models\Workspace;
use LogicException;

/**
 * Request scoped holder for the workspace (tenant) the current request is acting in.
 *
 * Filled by the EnsureWorkspaceMember middleware, so services and controllers can read the
 * tenant and the user's role without querying the membership again.
 */
class CurrentWorkspace
{
    private ?Workspace $workspace = null;

    private ?WorkspaceRole $role = null;

    public function set(Workspace $workspace, WorkspaceRole $role): void
    {
        $this->workspace = $workspace;
        $this->role = $role;
    }

    public function has(): bool
    {
        return $this->workspace !== null;
    }

    public function get(): Workspace
    {
        return $this->workspace ?? throw new LogicException('No workspace has been resolved for this request.');
    }

    public function role(): WorkspaceRole
    {
        return $this->role ?? throw new LogicException('No workspace has been resolved for this request.');
    }

    public function id(): int
    {
        return $this->get()->getKey();
    }
}
