<?php

namespace Tests\Unit;

use App\Enums\TicketStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TicketStatusTransitionsTest extends TestCase
{
    /**
     * @return array<string, array{TicketStatus, TicketStatus, bool}>
     */
    public static function transitions(): array
    {
        return [
            'open to pending' => [TicketStatus::Open, TicketStatus::Pending, true],
            'open to solved' => [TicketStatus::Open, TicketStatus::Solved, true],
            'open to closed' => [TicketStatus::Open, TicketStatus::Closed, false],
            'pending to open' => [TicketStatus::Pending, TicketStatus::Open, true],
            'on hold to pending' => [TicketStatus::OnHold, TicketStatus::Pending, true],
            'on hold to closed' => [TicketStatus::OnHold, TicketStatus::Closed, false],
            'solved to open' => [TicketStatus::Solved, TicketStatus::Open, true],
            'solved to closed' => [TicketStatus::Solved, TicketStatus::Closed, true],
            'solved to pending' => [TicketStatus::Solved, TicketStatus::Pending, false],
            'closed to open' => [TicketStatus::Closed, TicketStatus::Open, false],
        ];
    }

    #[DataProvider('transitions')]
    public function test_transition_rules(TicketStatus $from, TicketStatus $to, bool $allowed): void
    {
        $this->assertSame($allowed, $from->canTransitionTo($to));
    }

    public function test_only_closed_is_final(): void
    {
        $final = array_filter(TicketStatus::cases(), fn (TicketStatus $status) => $status->isFinal());

        $this->assertSame([TicketStatus::Closed], array_values($final));
    }

    public function test_every_status_can_be_reached(): void
    {
        $reachable = collect(TicketStatus::cases())->flatMap->transitions()->unique(fn ($s) => $s->value);

        $this->assertCount(count(TicketStatus::cases()), $reachable);
    }
}
