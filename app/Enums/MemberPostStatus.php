<?php

namespace App\Enums;

/**
 * Where a member's post for the Knowledge Base stands (phase 4, P4-2):
 * draft (the member is writing), submitted (with the editors), changes
 * requested (back with the member, with the editors' note), declined (with
 * a reason) or published (now a Knowledge Base post).
 */
enum MemberPostStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case ChangesRequested = 'changes_requested';
    case Declined = 'declined';
    case Published = 'published';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Submitted => 'With the editors',
            self::ChangesRequested => 'Changes asked for',
            self::Declined => 'Declined',
            self::Published => 'Published',
        };
    }

    /** The member can still change it. */
    public function isEditable(): bool
    {
        return in_array($this, [self::Draft, self::ChangesRequested], true);
    }
}
