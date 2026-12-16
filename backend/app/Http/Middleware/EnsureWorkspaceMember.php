<?php

namespace App\Http\Middleware;

use App\Enums\WorkspaceRole;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the `{workspace}` route parameter into the current tenant.
 *
 * Non-members get a 404 so the existence of other tenants is never revealed. The user's role is
 * loaded once and cached on the workspace, so later policy checks do not query it again.
 */
class EnsureWorkspaceMember
{
    public function __construct(private readonly CurrentWorkspace $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $workspace = $request->route('workspace');
        $user = $request->user();

        abort_unless($workspace instanceof Workspace && $user !== null, Response::HTTP_NOT_FOUND);

        $role = $workspace->members()
            ->whereKey($user->getKey())
            ->value('workspace_user.role');

        abort_if($role === null, Response::HTTP_NOT_FOUND);

        $role = WorkspaceRole::from($role);
        $workspace->rememberRole($user, $role);
        $this->current->set($workspace, $role);

        return $next($request);
    }
}
