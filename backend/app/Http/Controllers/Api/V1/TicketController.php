<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ticket\ListTicketsRequest;
use App\Http\Requests\Ticket\StoreTicketRequest;
use App\Http\Resources\TicketResource;
use App\Models\Workspace;
use App\Services\TicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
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
}
