<?php

namespace App\Mail;

use App\Models\Ticket;
use App\Models\TicketMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

class CustomerRepliedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /** The email quotes the start of the reply; the rest is on the ticket. */
    public const QUOTE_LENGTH = 600;

    public function __construct(
        public readonly Ticket $ticket,
        public readonly TicketMessage $message,
    ) {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        $customer = $this->ticket->customer?->name ?? 'The customer';

        return new Envelope(subject: "[{$this->ticket->workspace->name}] {$customer} replied on {$this->ticket->reference}: {$this->ticket->subject}");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.customer-replied', with: [
            'ticket' => $this->ticket,
            'customer' => $this->ticket->customer?->name ?? 'The customer',
            'quote' => Str::limit($this->message->body, self::QUOTE_LENGTH),
            'url' => TicketUrl::for($this->ticket),
        ]);
    }
}
