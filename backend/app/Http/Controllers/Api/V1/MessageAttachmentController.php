<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\MessageAttachment;
use App\Models\Ticket;
use App\Models\Workspace;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MessageAttachmentController extends Controller
{
    /**
     * Download a file through the API, so only members of the ticket's workspace can fetch it.
     */
    public function __invoke(Workspace $workspace, Ticket $ticket, MessageAttachment $attachment): StreamedResponse
    {
        // The route binding already looked the attachment up through this ticket's messages.
        Gate::authorize('view', $ticket);

        $disk = Storage::disk($attachment->disk);
        abort_unless($disk->exists($attachment->path), Response::HTTP_NOT_FOUND, 'The file is no longer available.');

        return $disk->download($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime_type,
            // Never let a browser render an uploaded file as a page of this app.
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
