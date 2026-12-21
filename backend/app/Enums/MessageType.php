<?php

namespace App\Enums;

enum MessageType: string
{
    /** Sent to the customer, or written by them. */
    case Reply = 'reply';

    /** Seen only by the team. */
    case Note = 'note';

    public function label(): string
    {
        return match ($this) {
            self::Reply => 'Public reply',
            self::Note => 'Internal note',
        };
    }

    public function isPublic(): bool
    {
        return $this === self::Reply;
    }
}
