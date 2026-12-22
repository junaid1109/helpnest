<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ticket\ChangeTicketStatusRequest;
use App\Http\Resources\TicketResource;
use App\Models\Ticket;
use App\Models\Workspace;
use App\Services\TicketStatusService;

class TicketStatusController extends Controller
{
    public function __construct(private readonly TicketStatusService $statuses) {}

    public function __invoke(ChangeTicketStatusRequest $request, Workspace $workspace, Ticket $ticket): TicketResource
    {
        $ticket = $this->statuses->transition($ticket, TicketStatus::from($request->validated('status')), $request->user());

        return TicketResource::make($ticket->load(['customer', 'assignee', 'creator']));
    }
}
