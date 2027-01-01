<?php

namespace App\Services;

use App\Mail\CustomerRepliedMail;
use App\Mail\TicketAssignedMail;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Notifications\CustomerReplied;
use App\Notifications\TicketAssigned;
use App\Support\NotificationPreferences;
use Illuminate\Support\Facades\Mail;

/**
 * Decides who hears about what happens on a ticket. Nobody is told about their own actions.
 * The bell always gets the notification; an email is queued too for those who want one.
 */
class TicketNotifier
{
    public function assigned(Ticket $ticket, User $assignee, ?User $actor): void
    {
        if ($actor !== null && $actor->is($assignee)) {
            return;
        }

        $assignee->notify(new TicketAssigned($ticket, $actor));

        if (NotificationPreferences::wantsEmail($assignee, NotificationPreferences::ASSIGNED)) {
            Mail::to($assignee)->queue(new TicketAssignedMail($ticket, $actor?->name));
        }
    }

    public function customerReplied(Ticket $ticket, TicketMessage $message): void
    {
        $assignee = $ticket->assignee_id === null ? null : User::find($ticket->assignee_id);

        if ($assignee === null) {
            return;
        }

        $assignee->notify(new CustomerReplied($ticket, $message));

        if (NotificationPreferences::wantsEmail($assignee, NotificationPreferences::CUSTOMER_REPLIED)) {
            Mail::to($assignee)->queue(new CustomerRepliedMail($ticket, $message));
        }
    }
}
