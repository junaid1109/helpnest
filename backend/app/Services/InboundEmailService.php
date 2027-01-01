<?php

namespace App\Services;

use App\Enums\MessageType;
use App\Enums\TicketChannel;
use App\Enums\TicketStatus;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\Workspace;
use App\Support\EmailReplyText;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Turns an email a customer sent into a ticket, or into a reply on the ticket it answers.
 *
 * A reply is recognised by its In-Reply-To or References headers pointing at an earlier message
 * of the ticket, or by the ticket's reference in brackets in the subject, such as "[#42]". Either
 * way it has to come from the ticket's own customer, and a closed ticket is never reopened: the
 * email starts a new ticket instead.
 */
class InboundEmailService
{
    public function __construct(
        private readonly TicketService $tickets,
        private readonly TicketMessageService $messages,
    ) {}

    /**
     * @param  array{to: list<string>, from: array{email: string, name?: string|null}, subject?: string|null, text: string, message_id?: string|null, in_reply_to?: string|null, references?: list<string>}  $email
     * @return array{status: 'created'|'replied'|'duplicate'|'ignored', ticket: Ticket|null, reason?: string}
     */
    public function receive(array $email): array
    {
        $workspace = $this->workspaceFor($email['to']);

        if ($workspace === null) {
            return ['status' => 'ignored', 'ticket' => null, 'reason' => 'No workspace uses this address.'];
        }

        $messageId = $this->normalizeId($email['message_id'] ?? null);

        if ($messageId !== null && ($seen = $this->messageWithId($workspace, $messageId))) {
            return ['status' => 'duplicate', 'ticket' => $seen->ticket];
        }

        $from = Customer::normalizeEmail($email['from']['email']);
        $body = Str::limit(EmailReplyText::clean($email['text']), (int) config('helpnest.inbound_email.max_body'), '');

        $thread = $this->ticketAnswered($workspace, $email, $from);

        if ($thread !== null) {
            $this->messages->receiveFromCustomer($thread, $body, $messageId);

            return ['status' => 'replied', 'ticket' => $thread];
        }

        $ticket = DB::transaction(function () use ($workspace, $email, $from, $body, $messageId) {
            $ticket = $this->tickets->create($workspace, null, [
                'subject' => $this->subject($email['subject'] ?? null),
                'channel' => TicketChannel::Email->value,
                'customer' => ['email' => $from, 'name' => $email['from']['name'] ?? null],
            ]);

            $ticket->messages()->create([
                'type' => MessageType::Reply,
                'customer_id' => $ticket->customer_id,
                'body' => $body,
                'email_message_id' => $messageId,
            ]);

            return $ticket;
        });

        return ['status' => 'created', 'ticket' => $ticket];
    }

    /**
     * The workspace an email was sent to: slug@domain, or anything+slug@domain.
     *
     * @param  list<string>  $recipients
     */
    public function workspaceFor(array $recipients): ?Workspace
    {
        $domain = strtolower((string) config('helpnest.inbound_email.domain'));

        foreach ($recipients as $recipient) {
            $address = strtolower(trim($recipient));

            if (! str_ends_with($address, '@'.$domain)) {
                continue;
            }

            $local = Str::before($address, '@');
            $slug = Str::contains($local, '+') ? Str::afterLast($local, '+') : $local;

            if ($workspace = Workspace::where('slug', $slug)->first()) {
                return $workspace;
            }
        }

        return null;
    }

    public static function addressFor(Workspace $workspace): string
    {
        return $workspace->slug.'@'.config('helpnest.inbound_email.domain');
    }

    private function ticketAnswered(Workspace $workspace, array $email, string $from): ?Ticket
    {
        $ids = collect([$email['in_reply_to'] ?? null, ...($email['references'] ?? [])])
            ->map(fn (?string $id) => $this->normalizeId($id))
            ->filter()
            ->unique()
            ->values();

        $ticket = null;

        if ($ids->isNotEmpty()) {
            $ticket = Ticket::query()
                ->where('workspace_id', $workspace->id)
                ->whereHas('messages', fn ($query) => $query->whereIn('email_message_id', $ids))
                ->latest('id')
                ->first();
        }

        if ($ticket === null && preg_match('/\[#(\d+)\]/', (string) ($email['subject'] ?? ''), $match) === 1) {
            $ticket = $workspace->tickets()->where('number', (int) $match[1])->first();
        }

        if ($ticket === null || $ticket->status === TicketStatus::Closed) {
            return null;
        }

        // Only the ticket's own customer can add to it; anyone else starts their own ticket.
        $customerEmail = Customer::whereKey($ticket->customer_id)->value('email');

        return $customerEmail === $from ? $ticket->setRelation('workspace', $workspace) : null;
    }

    private function messageWithId(Workspace $workspace, string $messageId): ?TicketMessage
    {
        return TicketMessage::query()
            ->where('email_message_id', $messageId)
            ->whereHas('ticket', fn ($query) => $query->where('workspace_id', $workspace->id))
            ->with('ticket')
            ->first();
    }

    private function subject(?string $subject): string
    {
        // "Re:", "Fwd:" and another ticket's "[#42]" mean nothing on a new ticket.
        $clean = (string) preg_replace('/^\s*((re|fwd?|aw|wg)\s*:\s*)+/i', '', (string) $subject);
        $clean = trim((string) preg_replace('/\[#\d+\]\s*/', '', $clean));

        return Str::limit($clean === '' ? '(no subject)' : $clean, 200, '');
    }

    private function normalizeId(?string $id): ?string
    {
        $id = trim((string) $id, " \t\n\r\0\x0B<>");

        return $id === '' ? null : Str::limit($id, 255, '');
    }
}
