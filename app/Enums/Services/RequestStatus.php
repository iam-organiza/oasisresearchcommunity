<?php

namespace App\Enums\Services;

/**
 * Where a service request stands: sent (waiting for a quote), quoted
 * (waiting for the member), accepted (the fee is on their account, to
 * pay), in progress (paid; OASIS is doing the work), completed, declined
 * (OASIS cannot take it on), or withdrawn (the member said no).
 */
enum RequestStatus: string
{
    case Sent = 'sent';
    case Quoted = 'quoted';
    case Accepted = 'accepted';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Declined = 'declined';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::Sent => 'Waiting for a quote',
            self::Quoted => 'Quote ready',
            self::Accepted => 'Waiting for payment',
            self::InProgress => 'In progress',
            self::Completed => 'Completed',
            self::Declined => 'Declined',
            self::Withdrawn => 'Withdrawn',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, [self::Sent, self::Quoted, self::Accepted, self::InProgress], true);
    }
}
