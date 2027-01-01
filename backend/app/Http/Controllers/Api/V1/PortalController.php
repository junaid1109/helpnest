<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\TicketChannel;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\SubmitTicketRequest;
use App\Models\Workspace;
use App\Services\TicketService;
use Illuminate\Http\JsonResponse;

/**
 * The public side of a workspace, for customers without an account. It only ever shows the
 * workspace's name, so nothing about the team or other tickets leaks out.
 */
class PortalController extends Controller
{
    public function __construct(private readonly TicketService $tickets) {}

    public function show(Workspace $workspace): JsonResponse
    {
        return response()->json([
            'name' => $workspace->name,
            'slug' => $workspace->slug,
            'accepting_tickets' => (bool) $workspace->portal_enabled,
        ]);
    }

    public function store(SubmitTicketRequest $request, Workspace $workspace): JsonResponse
    {
        if (! $workspace->portal_enabled) {
            return response()->json(['message' => "{$workspace->name} is not taking requests through this form right now."], 403);
        }

        $ticket = $this->tickets->openFromCustomer(
            $workspace,
            $request->validated('email'),
            $request->validated('name'),
            $request->validated('subject'),
            $request->validated('message'),
            TicketChannel::Web,
        );

        return response()->json([
            'reference' => $ticket->reference,
            'message' => "Thanks, we have your request. Your reference is {$ticket->reference}.",
        ], 201);
    }
}
