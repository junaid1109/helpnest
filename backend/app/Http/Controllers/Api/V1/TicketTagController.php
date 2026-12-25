<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ticket\SyncTicketTagsRequest;
use App\Http\Resources\TicketResource;
use App\Models\Ticket;
use App\Models\Workspace;
use App\Services\TicketService;

class TicketTagController extends Controller
{
    public function __construct(private readonly TicketService $tickets) {}

    public function __invoke(SyncTicketTagsRequest $request, Workspace $workspace, Ticket $ticket): TicketResource
    {
        $ticket = $this->tickets->syncTags($ticket, $request->validated('tags'), $request->user());

        return TicketResource::make($ticket->load(['customer', 'assignee', 'creator', 'tags']));
    }
}
