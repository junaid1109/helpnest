<x-mail::message>
# {{ $customer }} replied

On {{ $ticket->reference }} **{{ $ticket->subject }}** in {{ $ticket->workspace->name }}:

<x-mail::panel>
{{ $quote }}
</x-mail::panel>

<x-mail::button :url="$url">
Reply in HelpNest
</x-mail::button>

You can turn these emails off in your HelpNest profile.
</x-mail::message>
