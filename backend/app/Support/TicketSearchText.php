<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Builds the text a ticket is found by: its subject, its customer, and every message on it
 * (internal notes included, since only the team searches).
 */
class TicketSearchText
{
    /** Long conversations are cut here; the start of a thread is what people search for. */
    public const MAX_LENGTH = 60_000;

    public static function build(int $ticketId): string
    {
        $ticket = DB::table('tickets')
            ->leftJoin('customers', 'customers.id', '=', 'tickets.customer_id')
            ->where('tickets.id', $ticketId)
            ->first(['tickets.subject', 'customers.name as customer_name', 'customers.email as customer_email']);

        if ($ticket === null) {
            return '';
        }

        $messages = DB::table('ticket_messages')
            ->where('ticket_id', $ticketId)
            ->orderBy('created_at')
            ->orderBy('id')
            ->pluck('body')
            ->all();

        $text = implode("\n", array_filter([
            $ticket->subject,
            $ticket->customer_name,
            $ticket->customer_email,
            ...$messages,
        ]));

        return mb_substr(mb_strtolower(preg_replace('/\s+/u', ' ', $text) ?? ''), 0, self::MAX_LENGTH);
    }

    public static function refresh(int $ticketId): void
    {
        DB::table('tickets')->where('id', $ticketId)->update(['search_text' => self::build($ticketId)]);
    }
}
