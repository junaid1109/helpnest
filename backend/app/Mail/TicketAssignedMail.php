<?php

namespace App\Mail;

use App\Models\Ticket;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class TicketAssignedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Ticket $ticket,
        public readonly ?string $actorName = null,
    ) {
        // Only send once the assignment is saved, so a rolled back change sends nothing.
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "[{$this->ticket->workspace->name}] {$this->ticket->reference} assigned to you: {$this->ticket->subject}");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.ticket-assigned', with: [
            'ticket' => $this->ticket,
            'actorName' => $this->actorName,
            'url' => TicketUrl::for($this->ticket),
        ]);
    }
}
