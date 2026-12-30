<?php

namespace App\Console\Commands;

use App\Services\SlaBreachDetector;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('helpnest:flag-sla-breaches')]
#[Description('Flag tickets that missed their first response or resolution target')]
class FlagSlaBreaches extends Command
{
    public function handle(SlaBreachDetector $detector): int
    {
        $flagged = $detector->flag();

        $this->info(sprintf(
            'Flagged %d missed first responses and %d missed resolutions.',
            $flagged['first_response'],
            $flagged['resolution'],
        ));

        return self::SUCCESS;
    }
}
