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
     * Where a ticket may go next. Closed is final: a closed conversation is reopened as a new ticket.
     *
     * @return list<self>
     */
    public function transitions(): array
    {
        return match ($this) {
            self::Open => [self::Pending, self::OnHold, self::Solved],
            self::Pending => [self::Open, self::OnHold, self::Solved],
            self::OnHold => [self::Open, self::Pending, self::Solved],
            self::Solved => [self::Open, self::Closed],
            self::Closed => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->transitions(), true);
    }

    public function isFinal(): bool
    {
        return $this->transitions() === [];
    }

    /**
     * @return list<self>
     */
    public static function active(): array
    {
        return array_values(array_filter(self::cases(), fn (self $status) => $status->isActive()));
    }
}
