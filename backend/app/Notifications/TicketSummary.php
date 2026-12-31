<?php

namespace App\Notifications;

use App\Models\Ticket;

/**
 * The ticket details every ticket notification carries, so the app can link to the ticket
 * without loading it. Notifications reach people across workspaces, so the workspace is named too.
 */
final class TicketSummary
{
    /**
     * @return array{workspace: array{slug: string, name: string}, ticket: array{number: int, reference: string, subject: string}}
     */
    public static function of(Ticket $ticket): array
    {
        return [
            'workspace' => ['slug' => $ticket->workspace->slug, 'name' => $ticket->workspace->name],
            'ticket' => [
                'number' => $ticket->number,
                'reference' => $ticket->reference,
                'subject' => $ticket->subject,
            ],
        ];
    }
}
