<?php

namespace App\Notifications\Events;

use App\Models\EventRegistration;

/**
 * The event's details as email facts: when, where, and the online link for
 * people with a confirmed place.
 */
final class EventFacts
{
    /**
     * @return list<array{0: string, 1: string}>
     */
    public static function for(EventRegistration $registration, bool $withLink): array
    {
        $event = $registration->event;
        $facts = [
            ['Event', $event->title],
            ['When', $event->whenLabel().' (Lagos time)'],
            ['Where', $event->placeLabel()],
        ];
        if ($withLink && $event->hasOnlinePart()) {
            $facts[] = ['Online link', $event->online_link ?: 'We will email it before the event.'];
        }

        return $facts;
    }
}
