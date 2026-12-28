<?php

namespace App\Support;

use App\Models\Ticket;
use App\Models\User;

/**
 * Fills the placeholders in a canned reply for one ticket.
 */
class CannedReplyRenderer
{
    /**
     * Placeholders people can use, with a short description for the editor.
     */
    public const PLACEHOLDERS = [
        'customer.name' => "Customer's full name",
        'customer.first_name' => "Customer's first name",
        'customer.email' => "Customer's email address",
        'customer.company' => "Customer's company",
        'ticket.number' => 'Ticket number, such as 42',
        'ticket.reference' => 'Ticket reference, such as #42',
        'ticket.subject' => 'Ticket subject',
        'agent.name' => 'Your full name',
        'agent.first_name' => 'Your first name',
        'workspace.name' => 'Workspace name',
    ];

    private const PATTERN = '/\{\{\s*([a-z_]+\.[a-z_]+)\s*\}\}/';

    /**
     * Placeholders in the text that are not in the list, so a typo is caught when saving.
     *
     * @return list<string>
     */
    public static function unknownPlaceholders(string $body): array
    {
        preg_match_all(self::PATTERN, $body, $matches);

        return array_values(array_unique(array_diff($matches[1], array_keys(self::PLACEHOLDERS))));
    }

    public function render(string $body, Ticket $ticket, User $agent): string
    {
        $customer = $ticket->customer;
        $values = [
            'customer.name' => $customer?->name ?? 'there',
            'customer.first_name' => $customer ? $this->firstName($customer->name) : 'there',
            'customer.email' => $customer?->email ?? '',
            'customer.company' => $customer?->company ?? '',
            'ticket.number' => (string) $ticket->number,
            'ticket.reference' => $ticket->reference,
            'ticket.subject' => $ticket->subject,
            'agent.name' => $agent->name,
            'agent.first_name' => $this->firstName($agent->name),
            'workspace.name' => $ticket->workspace->name,
        ];

        return preg_replace_callback(
            self::PATTERN,
            fn (array $match) => $values[$match[1]] ?? $match[0],
            $body,
        ) ?? $body;
    }

    private function firstName(string $name): string
    {
        return strtok(trim($name), ' ') ?: $name;
    }
}
