<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\WorkspaceRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Invitation\StoreInvitationRequest;
use App\Http\Resources\InvitationResource;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Services\InvitationService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class WorkspaceInvitationController extends Controller
{
    public function __construct(private readonly InvitationService $invitations) {}

    public function index(Workspace $workspace): AnonymousResourceCollection
    {
        Gate::authorize('manageMembers', $workspace);

        $pending = WorkspaceInvitation::query()
            ->whereBelongsTo($workspace)
            ->pending()
            ->with('inviter')
            ->latest()
            ->get();

        return InvitationResource::collection($pending);
    }

    public function store(StoreInvitationRequest $request, Workspace $workspace): InvitationResource
    {
        $invitation = $this->invitations->invite(
            $workspace,
            $request->user(),
            $request->validated('email'),
            WorkspaceRole::from($request->validated('role')),
        );

        return InvitationResource::make($invitation);
    }

    public function destroy(Workspace $workspace, WorkspaceInvitation $invitation): Response
    {
        Gate::authorize('manageMembers', $workspace);
        abort_unless($invitation->workspace_id === $workspace->id, Response::HTTP_NOT_FOUND);

        $this->invitations->revoke($invitation);

        return response()->noContent();
    }
}
