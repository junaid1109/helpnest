<?php

namespace App\Services;

use App\Enums\MessageType;
use App\Enums\TicketStatus;
use App\Models\MessageAttachment;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class TicketMessageService
{
    public function __construct(
        private readonly TicketStatusService $statuses,
        private readonly TicketNotifier $notifier,
    ) {}

    /**
     * Add a public reply or an internal note from a team member.
     */
    /**
     * @param  list<UploadedFile>  $files
     */
    public function postFromAgent(Ticket $ticket, User $author, MessageType $type, ?string $body, array $files = []): TicketMessage
    {
        if ($type->isPublic() && $ticket->status === TicketStatus::Closed) {
            throw ValidationException::withMessages([
                'type' => 'This ticket is closed. Add an internal note, or open a new ticket to reply.',
            ]);
        }

        $stored = [];

        try {
            return DB::transaction(function () use ($ticket, $author, $type, $body, $files, &$stored) {
                $message = $ticket->messages()->create([
                    'type' => $type,
                    'user_id' => $author->id,
                    'body' => $body ?? '',
                ]);

                foreach ($files as $file) {
                    $stored[] = $this->storeAttachment($ticket, $message, $file);
                }

                return $this->afterAgentMessage($ticket, $author, $type, $message->load('attachments'));
            });
        } catch (Throwable $e) {
            // Nothing was saved, so files already written to disk are orphans.
            foreach ($stored as $attachment) {
                $attachment->deleteFile();
            }

            throw $e;
        }
    }

    private function afterAgentMessage(Ticket $ticket, User $author, MessageType $type, TicketMessage $message): TicketMessage
    {
        // The first public answer from the team is what first response time is measured to.
        if ($type->isPublic() && $ticket->first_responded_at === null) {
            $ticket->first_responded_at = $message->created_at;
        }

        $ticket->touch();

        return $message->setRelation('user', $author);
    }

    private function storeAttachment(Ticket $ticket, TicketMessage $message, UploadedFile $file): MessageAttachment
    {
        $disk = config('helpnest.attachments.disk');
        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension());
        $path = $file->storeAs(
            "attachments/{$ticket->workspace_id}/{$ticket->id}",
            Str::uuid().($extension ? ".{$extension}" : ''),
            $disk,
        );

        return $message->attachments()->create([
            'disk' => $disk,
            'path' => $path,
            // Keep the name people recognise, without any folder part a browser may have sent.
            'original_name' => Str::limit(basename($file->getClientOriginalName()), 200, ''),
            'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
            'size' => $file->getSize(),
        ]);
    }

    /**
     * Record a message the customer sent, for example by replying to an email.
     */
    public function receiveFromCustomer(Ticket $ticket, string $body, ?string $emailMessageId = null): TicketMessage
    {
        return DB::transaction(function () use ($ticket, $body, $emailMessageId) {
            $message = $ticket->messages()->create([
                'type' => MessageType::Reply,
                'customer_id' => $ticket->customer_id,
                'body' => $body,
                'email_message_id' => $emailMessageId,
            ]);

            $this->statuses->reopenForCustomerReply($ticket);
            $ticket->touch();
            $ticket->customer?->forceFill(['last_contacted_at' => now()])->save();

            $this->notifier->customerReplied($ticket, $message);

            return $message;
        });
    }
}
