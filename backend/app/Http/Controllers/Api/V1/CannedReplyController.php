<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\CannedReply\SaveCannedReplyRequest;
use App\Http\Resources\CannedReplyResource;
use App\Models\CannedReply;
use App\Models\Workspace;
use App\Support\CannedReplyRenderer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class CannedReplyController extends Controller
{
    public function __construct(private readonly CannedReplyRenderer $renderer) {}

    /**
     * Most used first, so the composer can show the likely answer at the top.
     */
    public function index(Request $request, Workspace $workspace): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', [CannedReply::class, $workspace]);
        $request->validate(['q' => ['sometimes', 'nullable', 'string', 'max:120']]);

        $term = mb_strtolower(trim((string) $request->query('q')));

        $replies = $workspace->cannedReplies()
            ->with('creator:id,name')
            ->when($term !== '', fn ($query) => $query->where(fn ($query) => $query
                ->whereRaw("lower(title) like ? escape '!'", ['%'.$this->escapeLike($term).'%'])
                ->orWhereRaw("shortcut like ? escape '!'", [$this->escapeLike(ltrim($term, '/')).'%'])))
            ->orderByDesc('times_used')
            ->orderBy('title')
            ->get();

        return CannedReplyResource::collection($replies);
    }

    public function placeholders(Workspace $workspace): JsonResponse
    {
        Gate::authorize('viewAny', [CannedReply::class, $workspace]);

        return response()->json(collect(CannedReplyRenderer::PLACEHOLDERS)
            ->map(fn (string $label, string $key) => ['placeholder' => '{{'.$key.'}}', 'label' => $label])
            ->values());
    }

    public function store(SaveCannedReplyRequest $request, Workspace $workspace): JsonResponse
    {
        $reply = $workspace->cannedReplies()->create($request->validated() + ['created_by' => $request->user()->id]);

        return CannedReplyResource::make($reply->load('creator:id,name'))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(SaveCannedReplyRequest $request, Workspace $workspace, CannedReply $cannedReply): CannedReplyResource
    {
        $cannedReply->update($request->validated());

        return CannedReplyResource::make($cannedReply->load('creator:id,name'));
    }

    public function destroy(Workspace $workspace, CannedReply $cannedReply): Response
    {
        Gate::authorize('delete', $cannedReply);

        $cannedReply->delete();

        return response()->noContent();
    }

    /**
     * Fill the placeholders for one ticket. The text goes into the composer to be edited and sent,
     * so this also counts the reply as used.
     */
    public function render(Request $request, Workspace $workspace, CannedReply $cannedReply): JsonResponse
    {
        Gate::authorize('view', $cannedReply);

        $number = $request->validate([
            'ticket' => ['required', 'integer', Rule::exists('tickets', 'number')
                ->where('workspace_id', $workspace->id)
                ->whereNull('deleted_at')],
        ])['ticket'];

        $ticket = $workspace->tickets()->where('number', $number)->with('customer')->firstOrFail();
        $ticket->setRelation('workspace', $workspace);

        $cannedReply->increment('times_used');

        return response()->json(['body' => $this->renderer->render($cannedReply->body, $ticket, $request->user())]);
    }

    /**
     * Escape LIKE wildcards with "!", which every supported database accepts as an escape character.
     */
    private function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }
}
