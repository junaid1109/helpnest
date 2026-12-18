<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Workspace\TransferOwnershipRequest;
use App\Http\Resources\WorkspaceResource;
use App\Models\User;
use App\Models\Workspace;
use App\Services\WorkspaceService;

class WorkspaceOwnershipController extends Controller
{
    public function __construct(private readonly WorkspaceService $workspaces) {}

    /**
     * Transfer ownership and return the workspace as the previous owner now sees it.
     */
    public function __invoke(TransferOwnershipRequest $request, Workspace $workspace): WorkspaceResource
    {
        $this->workspaces->transferOwnership($workspace, User::findOrFail($request->integer('user_id')));

        $updated = $request->user()
            ->workspaces()
            ->whereKey($workspace->getKey())
            ->with('owner')
            ->withCount('members')
            ->firstOrFail();

        return WorkspaceResource::make($updated);
    }
}
