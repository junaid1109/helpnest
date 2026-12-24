<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ticket\BulkTicketRequest;
use App\Models\Workspace;
use App\Services\BulkTicketService;
use Illuminate\Http\JsonResponse;

class BulkTicketController extends Controller
{
    public function __construct(private readonly BulkTicketService $bulk) {}

    public function __invoke(BulkTicketRequest $request, Workspace $workspace): JsonResponse
    {
        $result = $this->bulk->run(
            $workspace,
            $request->user(),
            array_map('intval', $request->validated('numbers')),
            $request->safe()->except('numbers'),
        );

        return response()->json($result);
    }
}
