<?php

namespace App\Enums;

enum TicketStatus: string
{
    case Open = 'open';
    case Pending = 'pending';
    case OnHold = 'on_hold';
    case Solved = 'solved';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Pending => 'Pending',
            self::OnHold => 'On hold',
            self::Solved => 'Solved',
            self::Closed => 'Closed',
        };
    }

    /**
     * Whether the ticket still needs work from the team.
     */
    public function isActive(): bool
    {
        return in_array($this, [self::Open, self::Pending, self::OnHold], true);
    }

    /**
     * @return list<self>
     */
    public static function active(): array
    {
        return array_values(array_filter(self::cases(), fn (self $status) => $status->isActive()));
    }
}
