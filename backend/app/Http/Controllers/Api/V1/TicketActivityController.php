<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\TicketActivityResource;
use App\Models\Ticket;
use App\Models\Workspace;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class TicketActivityController extends Controller
{
    public function __invoke(Workspace $workspace, Ticket $ticket): AnonymousResourceCollection
    {
        Gate::authorize('view', $ticket);

        return TicketActivityResource::collection($ticket->activities()->with('user:id,name')->get());
    }
}
