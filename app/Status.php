<?php

declare(strict_types=1);

namespace App;

enum Status: string
{
    case Held = 'held';
    case Confirmed = 'confirmed';
    case Waiting = 'waiting';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    public function occupies(): bool
    {
        return in_array($this, [self::Held, self::Confirmed], true);
    }
}
