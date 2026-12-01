<?php

namespace App\Enums\Opportunities;

/**
 * What an opportunity is (phase 4, P4-1; roadmap: scholarships, grants,
 * jobs and consultancies).
 */
enum OpportunityKind: string
{
    case Scholarship = 'scholarship';
    case Grant = 'grant';
    case Job = 'job';
    case Consultancy = 'consultancy';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Scholarship => 'Scholarship',
            self::Grant => 'Grant',
            self::Job => 'Job',
            self::Consultancy => 'Consultancy',
            self::Other => 'Other opportunity',
        };
    }

    /** For filters and headings: "Scholarships", "Other". */
    public function plural(): string
    {
        return match ($this) {
            self::Scholarship => 'Scholarships',
            self::Grant => 'Grants',
            self::Job => 'Jobs',
            self::Consultancy => 'Consultancies',
            self::Other => 'Other',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $kind) => ['value' => $kind->value, 'label' => $kind->label()], self::cases());
    }
}
