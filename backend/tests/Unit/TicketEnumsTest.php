<?php

namespace Tests\Unit;

use App\Enums\TicketChannel;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use PHPUnit\Framework\TestCase;

class TicketEnumsTest extends TestCase
{
    public function test_only_open_pending_and_on_hold_are_active(): void
    {
        $this->assertSame(
            [TicketStatus::Open, TicketStatus::Pending, TicketStatus::OnHold],
            TicketStatus::active(),
        );
        $this->assertFalse(TicketStatus::Solved->isActive());
        $this->assertSame('On hold', TicketStatus::OnHold->label());
    }

    public function test_priority_weights_are_ordered(): void
    {
        $weights = array_map(fn (TicketPriority $priority) => $priority->weight(), TicketPriority::cases());

        $this->assertSame([1, 2, 3, 4], $weights);
    }

    public function test_every_channel_has_a_label(): void
    {
        foreach (TicketChannel::cases() as $channel) {
            $this->assertNotSame('', $channel->label());
        }
    }
}
