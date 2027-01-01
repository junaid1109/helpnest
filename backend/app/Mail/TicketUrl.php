<?php

namespace App\Mail;

use App\Models\Ticket;

final class TicketUrl
{
    /** Where a ticket opens in the web app. */
    public static function for(Ticket $ticket): string
    {
        return rtrim((string) config('app.frontend_url'), '/')
            ."/w/{$ticket->workspace->slug}/tickets/{$ticket->number}";
    }
}
