<?php

namespace App\Enums\Events;

use App\Enums\Membership\InductionEvent;

/**
 * What sort of event it is: one of the three induction events every new
 * member attends (company profile 3.3), or a workshop or webinar.
 */
enum EventKind: string
{
    case InteractiveForum = 'forum';
    case NationalConference = 'conference';
    case CertificationProgramme = 'certification';
    case Workshop = 'workshop';
    case Webinar = 'webinar';

    public function label(): string
    {
        return $this->induction()?->label() ?? match ($this) {
            self::Workshop => 'Workshop',
            default => 'Webinar',
        };
    }

    /** The induction event this is, for the three that count as one. */
    public function induction(): ?InductionEvent
    {
        return InductionEvent::tryFrom($this->value);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $kind) => ['value' => $kind->value, 'label' => $kind->label()], self::cases());
    }
}
