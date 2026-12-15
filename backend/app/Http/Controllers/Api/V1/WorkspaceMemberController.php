<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\WorkspaceRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workspace\UpdateMemberRequest;
use App\Http\Resources\MemberResource;
use App\Models\User;
use App\Models\Workspace;
use App\Services\WorkspaceService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class WorkspaceMemberController extends Controller
{
    public function __construct(private readonly WorkspaceService $workspaces) {}

    public function index(Workspace $workspace): AnonymousResourceCollection
    {
        Gate::authorize('view', $workspace);

        return MemberResource::collection($workspace->members()->orderBy('name')->get());
    }

    public function update(UpdateMemberRequest $request, Workspace $workspace, User $member): MemberResource
    {
        abort_unless($workspace->hasMember($member), Response::HTTP_NOT_FOUND);

        $this->workspaces->changeRole($workspace, $member, WorkspaceRole::from($request->validated('role')));

        return MemberResource::make($workspace->members()->whereKey($member->id)->firstOrFail());
    }

    public function destroy(Workspace $workspace, User $member): Response
    {
        Gate::authorize('manageMembers', $workspace);
        abort_unless($workspace->hasMember($member), Response::HTTP_NOT_FOUND);

        $this->workspaces->removeMember($workspace, $member);

        return response()->noContent();
    }
}
