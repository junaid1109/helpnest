<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ticket\ListTicketsRequest;
use App\Http\Requests\Ticket\StoreTicketRequest;
use App\Http\Requests\Ticket\UpdateTicketRequest;
use App\Http\Resources\TicketResource;
use App\Models\Ticket;
use App\Models\Workspace;
use App\Services\TicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class TicketController extends Controller
{
    public function __construct(private readonly TicketService $tickets) {}

    public function index(ListTicketsRequest $request, Workspace $workspace): AnonymousResourceCollection
    {
        return TicketResource::collection(
            $this->tickets->list($workspace, $request->user(), $request->validated())
        );
    }

    public function store(StoreTicketRequest $request, Workspace $workspace): JsonResponse
    {
        $ticket = $this->tickets->create($workspace, $request->user(), $request->validated());

        return TicketResource::make($ticket)->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Workspace $workspace, Ticket $ticket): TicketResource
    {
        Gate::authorize('view', $ticket);

        return TicketResource::make($ticket->load(['customer', 'assignee', 'creator', 'tags']));
    }

    public function update(UpdateTicketRequest $request, Workspace $workspace, Ticket $ticket): TicketResource
    {
        $ticket = $this->tickets->update($ticket, $request->validated(), $request->user());

        return TicketResource::make($ticket->load(['customer', 'assignee', 'creator', 'tags']));
    }

    public function destroy(Workspace $workspace, Ticket $ticket): HttpResponse
    {
        Gate::authorize('delete', $ticket);

        $ticket->delete();

        return response()->noContent();
    }
}
