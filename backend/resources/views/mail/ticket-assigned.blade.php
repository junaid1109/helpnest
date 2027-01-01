<x-mail::message>
# {{ $ticket->reference }} is yours

{{ $actorName ? "{$actorName} assigned you a ticket" : 'A ticket was assigned to you' }} in {{ $ticket->workspace->name }}.

**{{ $ticket->subject }}**
@if ($ticket->customer)
From {{ $ticket->customer->name }} · {{ ucfirst($ticket->priority->value) }} priority
@endif

<x-mail::button :url="$url">
Open the ticket
</x-mail::button>

You can turn these emails off in your HelpNest profile.
</x-mail::message>
