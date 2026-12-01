<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Events\EventAccess;
use App\Enums\Events\EventFormat;
use App\Enums\Events\EventKind;
use App\Enums\Events\EventStatus;
use App\Enums\Events\RegistrationStatus;
use App\Http\Controllers\Controller;
use App\Membership\EventRegistrations;
use App\Models\Event;
use App\Models\State;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Staff create, publish and cancel events (phase 3, P3-1).
 */
class EventController extends Controller
{
    private const TABS = ['upcoming', 'past', 'drafts', 'cancelled'];

    public function index(Request $request): Response
    {
        $show = in_array($request->query('show'), self::TABS, true) ? (string) $request->query('show') : 'upcoming';
        $search = Str::limit(trim((string) $request->query('search', '')), 100, '');
        $today = now()->startOfDay();

        $events = $this->tab($show)
            ->with('state')
            ->when($search !== '', fn (Builder $query) => $query->where('title', 'like', '%'.str_replace(['%', '_', '\\'], '', $search).'%'))
            ->withCount([
                'registrations as placed' => fn ($query) => $query->where('status', RegistrationStatus::Confirmed->value),
                'registrations as awaiting' => fn ($query) => $query->where('status', RegistrationStatus::AwaitingPayment->value),
                'registrations as attended' => fn ($query) => $query->where('status', RegistrationStatus::Confirmed->value)->whereNotNull('attended_at'),
            ])
            ->orderBy('starts_at', $show === 'past' ? 'desc' : 'asc')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Event $event) => [
                'id' => $event->id,
                'title' => $event->title,
                'kind' => $event->kind->label(),
                'date' => $event->starts_at->format('D j M Y'),
                'when' => $event->whenLabel(),
                // Whole days from today to the start: negative once it has begun.
                'days' => (int) $today->diffInDays($event->starts_at->startOfDay(), absolute: false),
                'place' => $event->format === EventFormat::Online ? 'Online' : ($event->state->name ?? $event->venue ?? 'In person'),
                'format' => $event->format->label(),
                'price' => $event->priceLabel(),
                'access' => $event->access->label(),
                'members_only' => $event->access === EventAccess::MembersOnly,
                'status' => $event->status->value,
                'placed' => (int) $event->getAttribute('placed'),
                'awaiting' => (int) $event->getAttribute('awaiting'),
                'attended' => (int) $event->getAttribute('attended'),
                'capacity' => $event->capacity,
                'edit_url' => route('admin.events.edit', $event),
                'registrations_url' => route('admin.events.registrations', $event),
                'public_url' => $event->status === EventStatus::Draft ? null : route('events.show', $event->slug),
            ]);

        return Inertia::render('admin/events/index', [
            'events' => $events,
            'show' => $show,
            'search' => $search,
            'counts' => collect(self::TABS)->mapWithKeys(fn (string $tab) => [$tab => $this->tab($tab)->count()]),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/events/form', [...$this->formOptions(), 'event' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $event = new Event($data);
        $event->forceFill([
            'slug' => Event::uniqueSlug($data['title'], CarbonImmutable::parse($data['starts_at'])),
            'status' => EventStatus::Draft,
            'created_by' => $request->user()->id,
        ])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Saved as a draft. Publish it when it is ready to be seen.']);

        return to_route('admin.events.edit', $event);
    }

    public function edit(Event $event): Response
    {
        return Inertia::render('admin/events/form', [
            ...$this->formOptions(),
            'event' => [
                'id' => $event->id,
                'title' => $event->title,
                'kind' => $event->kind->value,
                'format' => $event->format->value,
                'access' => $event->access->value,
                'summary' => $event->summary,
                'description' => $event->description ?? '',
                'starts_at' => $event->starts_at->format('Y-m-d\TH:i'),
                'ends_at' => $event->ends_at->format('Y-m-d\TH:i'),
                'venue' => $event->venue ?? '',
                'state_id' => $event->state_id ? (string) $event->state_id : '',
                'online_link' => $event->online_link ?? '',
                'member_price' => (string) $event->member_price,
                'public_price' => $event->public_price === null ? '' : (string) $event->public_price,
                'capacity' => $event->capacity === null ? '' : (string) $event->capacity,
                'cpd_hours' => rtrim(rtrim((string) $event->cpd_hours, '0'), '.') ?: '0',
                'status' => $event->status->value,
                'over' => $event->isOver(),
                'cancel_reason' => $event->cancel_reason,
                'cancelled_on' => $event->cancelled_at?->format('j M Y'),
                'public_url' => $event->status === EventStatus::Draft ? null : route('events.show', $event->slug),
                'placed' => $event->placesTaken(),
                'awaiting' => $event->registrations()->where('status', RegistrationStatus::AwaitingPayment->value)->count(),
                'registrations_url' => route('admin.events.registrations', $event),
            ],
        ]);
    }

    public function update(Request $request, Event $event): RedirectResponse
    {
        abort_if($event->isCancelled(), 403, 'A cancelled event cannot be changed.');

        $event->fill($this->validated($request))->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => $event->isPublished() ? 'Saved. The public page shows the change.' : 'Saved.']);

        return to_route('admin.events.edit', $event);
    }

    public function publish(Event $event): RedirectResponse
    {
        if ($event->status !== EventStatus::Draft) {
            throw ValidationException::withMessages(['status' => 'Only a draft can be published.']);
        }
        if ($event->isOver()) {
            throw ValidationException::withMessages(['status' => 'This event has already ended. Change its dates to publish it.']);
        }

        $event->forceFill(['status' => EventStatus::Published, 'published_at' => now()])->save();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Published. It is now on the Events page.']);

        return to_route('admin.events.edit', $event);
    }

    public function cancel(Request $request, Event $event): RedirectResponse
    {
        if (! $event->isPublished() || $event->isOver()) {
            throw ValidationException::withMessages(['cancel_reason' => 'Only a published event that has not ended can be cancelled.']);
        }
        $reason = $request->validate(
            ['cancel_reason' => ['required', 'string', 'max:500']],
            ['cancel_reason.required' => 'Say why, so people know. It shows on the event page.'],
        )['cancel_reason'];

        $event->forceFill(['status' => EventStatus::Cancelled, 'cancelled_at' => now(), 'cancel_reason' => $reason])->save();
        $placed = $event->registrations()->where('status', RegistrationStatus::Confirmed->value)->count();
        EventRegistrations::eventCancelled($event, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => $placed > 0
            ? "Cancelled. We emailed the {$placed} ".($placed === 1 ? 'person' : 'people').' with a place; refund anyone who paid from their account.'
            : 'Cancelled. The event page now says so, with your reason.']);

        return to_route('admin.events.edit', $event);
    }

    public function destroy(Event $event): RedirectResponse
    {
        abort_unless($event->status === EventStatus::Draft, 403, 'Only drafts can be deleted; cancel a published event instead.');
        $event->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Draft deleted.']);

        return to_route('admin.events.index', ['show' => 'drafts']);
    }

    /**
     * @return Builder<Event>
     */
    private function tab(string $tab): Builder
    {
        $query = Event::query();

        return match ($tab) {
            'drafts' => $query->where('status', EventStatus::Draft->value),
            'cancelled' => $query->where('status', EventStatus::Cancelled->value),
            'past' => $query->where('status', EventStatus::Published->value)->where('ends_at', '<', now()),
            default => $query->where('status', EventStatus::Published->value)->where('ends_at', '>=', now()),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        return [
            'kinds' => EventKind::options(),
            'formats' => EventFormat::options(),
            'states' => State::query()->orderBy('name')->get(['id', 'name'])
                ->map(fn (State $state) => ['value' => (string) $state->id, 'label' => $state->name]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'kind' => ['required', Rule::enum(EventKind::class)],
            'format' => ['required', Rule::enum(EventFormat::class)],
            'access' => ['required', Rule::enum(EventAccess::class)],
            'summary' => ['required', 'string', 'max:300'],
            'description' => ['nullable', 'string', 'max:6000'],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'ends_at' => ['required', 'date_format:Y-m-d\TH:i', 'after:starts_at'],
            'venue' => [Rule::requiredIf(fn () => EventFormat::tryFrom((string) $request->input('format'))?->hasVenue() === true), 'nullable', 'string', 'max:200'],
            'state_id' => ['nullable', 'integer', 'exists:states,id'],
            'online_link' => ['nullable', 'url:https', 'max:500'],
            'member_price' => ['required', 'integer', 'min:0', 'max:10000000'],
            'public_price' => [Rule::requiredIf(fn () => $request->input('access') === EventAccess::Open->value), 'nullable', 'integer', 'min:0', 'max:10000000', 'gte:member_price'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'cpd_hours' => ['required', 'numeric', 'min:0', 'max:200', 'multiple_of:0.5'],
        ], [
            'title.required' => 'Give the event a title.',
            'summary.required' => 'Write a sentence or two for the Events list.',
            'starts_at.required' => 'Say when it starts.',
            'ends_at.required' => 'Say when it ends.',
            'ends_at.after' => 'The end must be after the start.',
            'venue.required' => 'Say where it happens.',
            'public_price.required' => 'Set the price for people who are not members (0 if free).',
            'public_price.gte' => 'The public price cannot be lower than the member price.',
            'online_link.url' => 'Use a full https:// link.',
            'cpd_hours.multiple_of' => 'Use whole or half hours.',
        ]);

        $format = EventFormat::from($data['format']);
        if (! $format->hasVenue()) {
            $data['venue'] = null;
        }
        if ($data['access'] === EventAccess::MembersOnly->value) {
            $data['public_price'] = null;
        }
        $data['starts_at'] = CarbonImmutable::parse($data['starts_at']);
        $data['ends_at'] = CarbonImmutable::parse($data['ends_at']);

        return $data;
    }
}
