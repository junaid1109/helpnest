<?php

namespace App\Notifications;

use App\Models\Ticket;
use App\Models\TicketMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Tells the assignee that the customer wrote back on their ticket.
 */
class CustomerReplied extends Notification
{
    use Queueable;

    public const EXCERPT_LENGTH = 140;

    public function __construct(
        public readonly Ticket $ticket,
        public readonly TicketMessage $message,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function databaseType(object $notifiable): string
    {
        return 'ticket.customer_replied';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $customer = $this->ticket->customer?->name ?? 'The customer';

        return [
            ...TicketSummary::of($this->ticket),
            'customer' => $this->ticket->customer?->name,
            'excerpt' => Str::limit(Str::squish($this->message->body), self::EXCERPT_LENGTH),
            'message' => "{$customer} replied on {$this->ticket->reference}",
        ];
    }
}
