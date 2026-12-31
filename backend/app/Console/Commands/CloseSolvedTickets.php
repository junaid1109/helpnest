<?php

namespace App\Console\Commands;

use App\Services\SolvedTicketCloser;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('helpnest:close-solved-tickets')]
#[Description('Close tickets that have stayed solved longer than their workspace allows')]
class CloseSolvedTickets extends Command
{
    public function handle(SolvedTicketCloser $closer): int
    {
        $this->info(sprintf('Closed %d solved tickets.', $closer->close()));

        return self::SUCCESS;
    }
}
