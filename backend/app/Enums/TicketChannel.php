<?php

namespace App\Enums;

enum TicketChannel: string
{
    case Web = 'web';
    case Email = 'email';
    case Chat = 'chat';
    case Phone = 'phone';
    case Api = 'api';

    public function label(): string
    {
        return match ($this) {
            self::Web => 'Web form',
            self::Email => 'Email',
            self::Chat => 'Live chat',
            self::Phone => 'Phone',
            self::Api => 'API',
        };
    }
}
