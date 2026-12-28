<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Models\Workspace;
use App\Services\TicketPresence;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class TicketPresenceController extends Controller
{
    public function __construct(private readonly TicketPresence $presence) {}

    /**
     * Heartbeat: "I have this ticket open (and am or am not typing)". Returns everyone else here.
     */
    public function store(Request $request, Workspace $workspace, Ticket $ticket): JsonResponse
    {
        Gate::authorize('view', $ticket);
        $data = $request->validate(['composing' => ['sometimes', 'boolean']]);

        return response()->json([
            'viewers' => $this->presence->heartbeat($ticket, $request->user(), (bool) ($data['composing'] ?? false)),
        ]);
    }

    public function destroy(Request $request, Workspace $workspace, Ticket $ticket): Response
    {
        Gate::authorize('view', $ticket);

        $this->presence->leave($ticket, $request->user());

        return response()->noContent();
    }
}
