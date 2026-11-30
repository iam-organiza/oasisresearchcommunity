<?php

namespace App\Enums\Events;

enum EventFormat: string
{
    case InPerson = 'in_person';
    case Online = 'online';
    case Hybrid = 'hybrid';

    public function label(): string
    {
        return match ($this) {
            self::InPerson => 'In person',
            self::Online => 'Online',
            self::Hybrid => 'In person and online',
        };
    }

    public function hasVenue(): bool
    {
        return $this !== self::Online;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $format) => ['value' => $format->value, 'label' => $format->label()], self::cases());
    }
}
