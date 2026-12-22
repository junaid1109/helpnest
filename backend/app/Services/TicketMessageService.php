<?php

namespace App\Services;

use App\Enums\MessageType;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TicketMessageService
{
    public function __construct(private readonly TicketStatusService $statuses) {}

    /**
     * Add a public reply or an internal note from a team member.
     */
    public function postFromAgent(Ticket $ticket, User $author, MessageType $type, string $body): TicketMessage
    {
        if ($type->isPublic() && $ticket->status === TicketStatus::Closed) {
            throw ValidationException::withMessages([
                'type' => 'This ticket is closed. Add an internal note, or open a new ticket to reply.',
            ]);
        }

        return DB::transaction(function () use ($ticket, $author, $type, $body) {
            $message = $ticket->messages()->create([
                'type' => $type,
                'user_id' => $author->id,
                'body' => $body,
            ]);

            // The first public answer from the team is what first response time is measured to.
            if ($type->isPublic() && $ticket->first_responded_at === null) {
                $ticket->first_responded_at = $message->created_at;
            }

            $ticket->touch();

            return $message->setRelation('user', $author);
        });
    }

    /**
     * Record a message the customer sent, for example by replying to an email.
     */
    public function receiveFromCustomer(Ticket $ticket, string $body): TicketMessage
    {
        return DB::transaction(function () use ($ticket, $body) {
            $message = $ticket->messages()->create([
                'type' => MessageType::Reply,
                'customer_id' => $ticket->customer_id,
                'body' => $body,
            ]);

            $this->statuses->reopenForCustomerReply($ticket);
            $ticket->touch();
            $ticket->customer?->forceFill(['last_contacted_at' => now()])->save();

            return $message;
        });
    }
}
