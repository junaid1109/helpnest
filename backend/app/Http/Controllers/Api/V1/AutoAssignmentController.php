<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Workspace;
use App\Services\RoundRobinAssigner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AutoAssignmentController extends Controller
{
    public function __construct(private readonly RoundRobinAssigner $assigner) {}

    public function show(Workspace $workspace): JsonResponse
    {
        Gate::authorize('view', $workspace);

        return $this->present($workspace);
    }

    /**
     * Turn round robin assignment of new tickets on or off.
     */
    public function update(Request $request, Workspace $workspace): JsonResponse
    {
        Gate::authorize('update', $workspace);

        $enabled = $request->validate(['enabled' => ['required', 'boolean']])['enabled'];

        $workspace->forceFill(['auto_assign' => (bool) $enabled])->save();

        return $this->present($workspace);
    }

    /**
     * Step in or out of auto-assignment yourself, for example while on leave.
     */
    public function availability(Request $request, Workspace $workspace): JsonResponse
    {
        Gate::authorize('view', $workspace);

        $available = (bool) $request->validate(['available' => ['required', 'boolean']])['available'];

        $workspace->members()->updateExistingPivot($request->user()->id, ['available' => $available]);

        return $this->present($workspace);
    }

    private function present(Workspace $workspace): JsonResponse
    {
        $pool = $this->assigner->pool($workspace);

        return response()->json([
            'enabled' => (bool) $workspace->auto_assign,
            'available_member_ids' => $pool,
            'available_members' => count($pool),
        ]);
    }
}
