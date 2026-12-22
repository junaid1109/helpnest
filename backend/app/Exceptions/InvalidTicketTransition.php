<?php

namespace App\Exceptions;

use App\Enums\TicketStatus;
use Illuminate\Validation\ValidationException;

class InvalidTicketTransition extends ValidationException
{
    public static function between(TicketStatus $from, TicketStatus $to): self
    {
        $allowed = array_map(fn (TicketStatus $status) => $status->label(), $from->transitions());

        $message = $from->isFinal()
            ? "{$from->label()} tickets cannot change status."
            : sprintf(
                'A ticket that is %s cannot become %s. It can become: %s.',
                strtolower($from->label()),
                strtolower($to->label()),
                implode(', ', array_map('strtolower', $allowed)),
            );

        return static::withMessages(['status' => $message]);
    }
}
