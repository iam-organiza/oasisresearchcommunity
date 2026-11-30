<?php

namespace App\Enums\Events;

/**
 * Where a registration stands. A free place is confirmed at once; a paid
 * one waits for its charge to be settled (paid online, recorded by the
 * Registrar, or waived). Withdrawn: the person took back an unpaid
 * registration, or OASIS cancelled the event before it was paid.
 */
enum RegistrationStatus: string
{
    case AwaitingPayment = 'awaiting_payment';
    case Confirmed = 'confirmed';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::AwaitingPayment => 'Waiting for payment',
            self::Confirmed => 'Place confirmed',
            self::Withdrawn => 'Withdrawn',
        };
    }
}
