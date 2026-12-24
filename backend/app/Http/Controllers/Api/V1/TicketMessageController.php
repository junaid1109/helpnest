<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\MessageType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ticket\StoreTicketMessageRequest;
use App\Http\Resources\TicketMessageResource;
use App\Models\Ticket;
use App\Models\Workspace;
use App\Services\TicketMessageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class TicketMessageController extends Controller
{
    public function __construct(private readonly TicketMessageService $messages) {}

    /**
     * The whole conversation for the team, notes included. ?type=reply shows what the customer sees.
     */
    public function index(Request $request, Workspace $workspace, Ticket $ticket): AnonymousResourceCollection
    {
        Gate::authorize('view', $ticket);

        $request->validate(['type' => ['sometimes', Rule::enum(MessageType::class)]]);

        $messages = $ticket->messages()
            ->with(['user:id,name', 'customer:id,name', 'attachments'])
            ->when($request->query('type'), fn ($query, string $type) => $query->where('type', $type))
            ->get();

        return TicketMessageResource::collection($messages);
    }

    public function store(StoreTicketMessageRequest $request, Workspace $workspace, Ticket $ticket): JsonResponse
    {
        $message = $this->messages->postFromAgent(
            $ticket,
            $request->user(),
            $request->messageType(),
            $request->validated('body'),
            $request->uploadedFiles(),
        );

        return TicketMessageResource::make($message)->response()->setStatusCode(Response::HTTP_CREATED);
    }
}
