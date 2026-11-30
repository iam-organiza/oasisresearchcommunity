<?php

namespace App\Enums\Events;

/**
 * Who can register, chosen per event (user's decision, 2026-11-29).
 */
enum EventAccess: string
{
    case MembersOnly = 'members';
    case Open = 'open';

    public function label(): string
    {
        return match ($this) {
            self::MembersOnly => 'Members only',
            self::Open => 'Open to everyone',
        };
    }
}
