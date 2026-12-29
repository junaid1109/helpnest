<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Sla\SaveSlaPoliciesRequest;
use App\Models\Workspace;
use App\Services\SlaPolicies;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class SlaPolicyController extends Controller
{
    public function __construct(private readonly SlaPolicies $policies) {}

    public function index(Workspace $workspace): JsonResponse
    {
        Gate::authorize('view', $workspace);

        return response()->json($this->policies->all($workspace));
    }

    public function update(SaveSlaPoliciesRequest $request, Workspace $workspace): JsonResponse
    {
        $this->policies->save($workspace, $request->validated('policies'));

        return response()->json($this->policies->all($workspace));
    }

    public function destroy(Workspace $workspace): JsonResponse
    {
        Gate::authorize('update', $workspace);

        $this->policies->reset($workspace);

        return response()->json($this->policies->all($workspace));
    }
}
