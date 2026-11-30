<?php

namespace App\Enums\Services;

/**
 * OASIS's paid services members can ask for at member rates (phase 4,
 * P4-3; user's choice, 2026-11-30). Each is priced by quote, per request.
 */
enum Service: string
{
    case Digitisation = 'digitisation';
    case Rebranding = 'rebranding';
    case DigitalMarketing = 'digital_marketing';
    case Consulting = 'consulting';

    public function label(): string
    {
        return match ($this) {
            self::Digitisation => 'Digitisation',
            self::Rebranding => 'Professional rebranding',
            self::DigitalMarketing => 'Digital marketing',
            self::Consulting => 'Consulting',
        };
    }

    /** As the home page describes OASIS's services. */
    public function description(): string
    {
        return match ($this) {
            self::Digitisation => 'Digitising your research work.',
            self::Rebranding => 'Your professional brand as a researcher.',
            self::DigitalMarketing => 'Getting your research and expertise seen online.',
            self::Consulting => 'Needs assessments, MEL and other research projects.',
        };
    }

    /**
     * @return list<array{value: string, label: string, description: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $service) => ['value' => $service->value, 'label' => $service->label(), 'description' => $service->description()], self::cases());
    }
}
