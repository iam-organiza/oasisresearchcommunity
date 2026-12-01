<?php

namespace App\Membership;

use App\Enums\Events\RegistrationStatus;
use App\Models\CpdEntry;
use App\Models\EventRegistration;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * A person's CPD record (phase 3, P3-3): OASIS events they attended, which
 * count as verified, and the activities they added themselves, shown as
 * self-recorded. There is no required minimum (user's decision,
 * 2026-11-29); the Registrar sees the record on upgrade requests.
 *
 * @phpstan-type CpdItem array{id: int|null, source: string, title: string, provider: string, on: string, date: string, year: int, hours: float, note: string|null, certificate_url: string|null, check_code: string|null}
 */
final class CpdRecord
{
    /**
     * Newest first.
     *
     * @return Collection<int, CpdItem>
     */
    public static function items(User $user): Collection
    {
        $list = [];

        $registrations = EventRegistration::query()
            ->where('user_id', $user->id)
            ->where('status', RegistrationStatus::Confirmed->value)
            ->whereNotNull('attended_at')
            ->with('event')
            ->get()
            ->filter(fn (EventRegistration $registration) => (float) $registration->event->cpd_hours > 0);
        foreach ($registrations as $registration) {
            $list[] = self::item(null, 'verified', $registration->event->title, 'OASIS Research Community', $registration->event->starts_at, (float) $registration->event->cpd_hours, null, route('membership.events.certificate', $registration), $registration->certificate_code);
        }

        foreach (CpdEntry::query()->where('user_id', $user->id)->get() as $entry) {
            $list[] = self::item($entry->id, 'self', $entry->title, (string) $entry->provider, $entry->activity_on, (float) $entry->hours, $entry->note, null);
        }

        usort($list, fn (array $a, array $b) => strcmp($b['date'], $a['date']));

        return new Collection($list);
    }

    /**
     * Hours by year, newest first, split into verified and self-recorded.
     *
     * @param  Collection<int, CpdItem>  $items
     * @return list<array{year: int, verified: float, self: float, total: float}>
     */
    public static function byYear(Collection $items): array
    {
        return array_values($items->groupBy('year')
            ->map(fn (Collection $year, int $key) => [
                'year' => $key,
                'verified' => round((float) $year->where('source', 'verified')->sum('hours'), 1),
                'self' => round((float) $year->where('source', 'self')->sum('hours'), 1),
                'total' => round((float) $year->sum('hours'), 1),
            ])
            ->sortByDesc('year')
            ->all());
    }

    /**
     * @return CpdItem
     */
    private static function item(?int $id, string $source, string $title, string $provider, CarbonImmutable $on, float $hours, ?string $note, ?string $certificateUrl, ?string $checkCode = null): array
    {
        return [
            'id' => $id,
            'source' => $source,
            'title' => $title,
            'provider' => $provider,
            'on' => $on->format('j M Y'),
            'date' => $on->toDateString(),
            'year' => (int) $on->format('Y'),
            'hours' => $hours,
            'note' => $note,
            'certificate_url' => $certificateUrl,
            // The code anyone can check at /events/certificates/{code}, printed on the CPD statement.
            'check_code' => $checkCode,
        ];
    }

    public static function hours(float $hours): string
    {
        $shown = rtrim(rtrim(number_format($hours, 1), '0'), '.');

        return $shown.' '.($hours === 1.0 ? 'hour' : 'hours');
    }
}
