<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tag\SaveTagRequest;
use App\Http\Resources\TagResource;
use App\Models\Tag;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class TagController extends Controller
{
    public function index(Workspace $workspace): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', [Tag::class, $workspace]);

        return TagResource::collection($workspace->tags()->withCount('tickets')->orderBy('name')->get());
    }

    public function store(SaveTagRequest $request, Workspace $workspace): JsonResponse
    {
        $tag = $workspace->tags()->create($request->validated() + ['color' => 'slate']);

        return TagResource::make($tag)->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(SaveTagRequest $request, Workspace $workspace, Tag $tag): TagResource
    {
        $tag->update($request->validated());

        return TagResource::make($tag->loadCount('tickets'));
    }

    public function destroy(Workspace $workspace, Tag $tag): Response
    {
        Gate::authorize('delete', $tag);

        $tag->delete();

        return response()->noContent();
    }
}
