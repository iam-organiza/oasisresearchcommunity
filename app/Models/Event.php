<?php

namespace App\Models;

use App\Enums\Events\EventAccess;
use App\Enums\Events\EventFormat;
use App\Enums\Events\EventKind;
use App\Enums\Events\EventStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * An OASIS event (phase 3): an induction event, workshop or webinar.
 * Staff create it as a draft, publish it, and can cancel it with a reason
 * that the public page shows. Times are Lagos time.
 *
 * @property int $id
 * @property string $slug
 * @property string $title
 * @property EventKind $kind
 * @property EventFormat $format
 * @property EventAccess $access
 * @property string $summary
 * @property string|null $description
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property string|null $venue
 * @property int|null $state_id
 * @property string|null $online_link
 * @property int $member_price
 * @property int|null $public_price
 * @property int|null $capacity
 * @property string $cpd_hours
 * @property EventStatus $status
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $cancelled_at
 * @property string|null $cancel_reason
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['title', 'kind', 'format', 'access', 'summary', 'description', 'starts_at', 'ends_at', 'venue', 'state_id', 'online_link', 'member_price', 'public_price', 'capacity', 'cpd_hours'])]
class Event extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => EventKind::class,
            'format' => EventFormat::class,
            'access' => EventAccess::class,
            'status' => EventStatus::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'published_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'member_price' => 'integer',
            'public_price' => 'integer',
            'capacity' => 'integer',
            'cpd_hours' => 'decimal:1',
        ];
    }

    /**
     * @return BelongsTo<State, $this>
     */
    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    /**
     * @return HasMany<EventRegistration, $this>
     */
    public function registrations(): HasMany
    {
        return $this->hasMany(EventRegistration::class);
    }

    /** Confirmed places taken: a paid place counts once it is paid. */
    public function placesTaken(): int
    {
        return $this->registrations()->where('status', 'confirmed')->count();
    }

    /** Places still free, or null when there is no limit. */
    public function placesLeft(): ?int
    {
        return $this->capacity === null ? null : max(0, $this->capacity - $this->placesTaken());
    }

    /** Registration is open from publishing until the event starts. */
    public function isOpenForRegistration(): bool
    {
        return $this->isPublished() && $this->starts_at->isFuture();
    }

    public function hasOnlinePart(): bool
    {
        return $this->format !== EventFormat::InPerson;
    }

    /**
     * Published and cancelled events: the ones with a public page.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->whereIn('status', [EventStatus::Published->value, EventStatus::Cancelled->value]);
    }

    public function isPublished(): bool
    {
        return $this->status === EventStatus::Published;
    }

    public function isCancelled(): bool
    {
        return $this->status === EventStatus::Cancelled;
    }

    public function isOver(): bool
    {
        return $this->ends_at->isPast();
    }

    public function isFree(): bool
    {
        return $this->member_price === 0 && ($this->access === EventAccess::MembersOnly || (int) $this->public_price === 0);
    }

    /**
     * "Sat 14 Feb 2027, 10:00 am to 4:00 pm", or the first and last days
     * when it runs over several.
     */
    public function whenLabel(): string
    {
        $starts = $this->starts_at;
        $ends = $this->ends_at;

        if ($starts->isSameDay($ends)) {
            return $starts->format('D j M Y, g:i a').' to '.$ends->format('g:i a');
        }

        return $starts->format('D j M Y, g:i a').' to '.$ends->format('D j M Y, g:i a');
    }

    /**
     * The prices as a line: "Free", "₦10,000 for members", or with the
     * public price beside it.
     */
    public function priceLabel(): string
    {
        $naira = fn (int $amount) => $amount === 0 ? 'free' : '₦'.number_format($amount);

        if ($this->isFree()) {
            return 'Free';
        }
        if ($this->access === EventAccess::MembersOnly) {
            return ucfirst($naira($this->member_price)).' for members';
        }

        return ucfirst($naira($this->member_price)).' for members, '.$naira((int) $this->public_price).' for everyone else';
    }

    /** Where it happens, as one line. */
    public function placeLabel(): string
    {
        $place = $this->format->hasVenue() ? trim(($this->venue ?? '').($this->state ? ', '.$this->state->name : ''), ', ') : '';

        return match ($this->format) {
            EventFormat::Online => 'Online',
            EventFormat::Hybrid => ($place !== '' ? $place : 'In person').', and online',
            default => $place !== '' ? $place : 'In person',
        };
    }

    /**
     * Schema.org Event data for the event page, so search engines can list it
     * with its date, place and price. The online link stays private: an
     * online event's location is this page, never the meeting address.
     *
     * @return array<string, mixed>
     */
    public function structuredData(?int $placesLeft = null): array
    {
        $page = route('events.show', $this->slug);
        $place = $this->format->hasVenue() ? array_filter([
            '@type' => 'Place',
            'name' => $this->venue ?: ($this->state ? 'The '.$this->state->name.' chapter' : null),
            'address' => array_filter([
                '@type' => 'PostalAddress',
                'addressRegion' => $this->state?->name,
                'addressCountry' => 'NG',
            ]),
        ]) : null;
        $online = $this->hasOnlinePart() ? ['@type' => 'VirtualLocation', 'url' => $page] : null;
        $offer = fn (int $price, string $name): array => [
            '@type' => 'Offer',
            'name' => $name,
            'price' => $price,
            'priceCurrency' => 'NGN',
            'url' => $page,
            'availability' => 'https://schema.org/'.($placesLeft === 0 ? 'SoldOut' : 'InStock'),
            'validFrom' => $this->created_at->toIso8601String(),
        ];

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Event',
            'name' => $this->title,
            'description' => $this->summary,
            'startDate' => $this->starts_at->toIso8601String(),
            'endDate' => $this->ends_at->toIso8601String(),
            'eventStatus' => 'https://schema.org/'.($this->isCancelled() ? 'EventCancelled' : 'EventScheduled'),
            'eventAttendanceMode' => 'https://schema.org/'.match ($this->format) {
                EventFormat::Online => 'OnlineEventAttendanceMode',
                EventFormat::Hybrid => 'MixedEventAttendanceMode',
                default => 'OfflineEventAttendanceMode',
            },
            'location' => array_values(array_filter([$place, $online])) ?: null,
            'image' => asset('images/oasis-logo.png'),
            'organizer' => ['@type' => 'Organization', 'name' => config('app.name'), 'url' => route('home')],
            'offers' => $this->access === EventAccess::MembersOnly
                ? [$offer($this->member_price, 'OASIS members')]
                : [$offer($this->member_price, 'OASIS members'), $offer((int) $this->public_price, 'Everyone else')],
            'url' => $page,
        ], fn (mixed $value): bool => $value !== null);
    }

    public function cpdLabel(): ?string
    {
        $hours = (float) $this->cpd_hours;
        if ($hours <= 0) {
            return null;
        }
        $shown = rtrim(rtrim(number_format($hours, 1), '0'), '.');

        return $shown.' CPD '.($hours === 1.0 ? 'hour' : 'hours');
    }

    /**
     * A slug from the title and the month, kept unique with a number.
     */
    public static function uniqueSlug(string $title, CarbonImmutable $startsAt): string
    {
        $base = Str::limit(Str::slug($title), 80, '').'-'.Str::lower($startsAt->format('M-Y'));
        $base = trim($base, '-');
        $slug = $base;
        $n = 2;
        while (self::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$n++;
        }

        return $slug;
    }
}
