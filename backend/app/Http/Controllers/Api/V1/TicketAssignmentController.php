<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ticket\AssignTicketRequest;
use App\Http\Resources\TicketResource;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Workspace;
use App\Services\TicketService;

class TicketAssignmentController extends Controller
{
    public function __construct(private readonly TicketService $tickets) {}

    public function __invoke(AssignTicketRequest $request, Workspace $workspace, Ticket $ticket): TicketResource
    {
        $assigneeId = $request->validated('assignee_id');
        $assignee = $assigneeId === null ? null : User::findOrFail($assigneeId);

        $ticket = $this->tickets->assign($ticket, $assignee, $request->user());

        return TicketResource::make($ticket->load(['customer', 'assignee', 'creator']));
    }
}
