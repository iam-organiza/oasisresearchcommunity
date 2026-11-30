<?php

namespace App\Enums\Opportunities;

/**
 * Suggested (sent in by a member, waiting for the editors), draft (staff
 * are preparing it), published (on the Opportunities page) or declined (a
 * suggestion the editors turned down, with a reason sent to the member).
 */
enum OpportunityStatus: string
{
    case Suggested = 'suggested';
    case Draft = 'draft';
    case Published = 'published';
    case Declined = 'declined';

    public function label(): string
    {
        return match ($this) {
            self::Suggested => 'Waiting for the editors',
            self::Draft => 'Draft',
            self::Published => 'Published',
            self::Declined => 'Declined',
        };
    }
}
