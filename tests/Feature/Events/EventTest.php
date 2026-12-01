<?php

namespace Tests\Feature\Events;

use App\Enums\Events\EventStatus;
use App\Enums\UserRole;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\State;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Events (phase 3, P3-1): staff create, publish and cancel; the public sees
 * published and cancelled ones, never drafts or the online link.
 */
class EventTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00', 'Africa/Lagos'));
    }

    private function staff(UserRole $role = UserRole::Registrar): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();

        return $user;
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function form(array $changes = []): array
    {
        return [
            'title' => 'Writing a research proposal',
            'kind' => 'workshop',
            'format' => 'hybrid',
            'access' => 'open',
            'summary' => 'A one-day workshop on planning and writing a fundable proposal.',
            'description' => "Morning: the question and the plan.\n\nAfternoon: budgets and ethics.",
            'starts_at' => '2027-02-13T10:00',
            'ends_at' => '2027-02-13T16:00',
            'venue' => 'OASIS Secretariat, Wuse 2',
            'state_id' => '',
            'online_link' => 'https://meet.example.test/proposal',
            'member_price' => '10000',
            'public_price' => '15000',
            'capacity' => '40',
            'cpd_hours' => '5.5',
            ...$changes,
        ];
    }

    private function event(array $attributes = []): Event
    {
        $event = new Event([
            'title' => 'Data cleaning webinar', 'kind' => 'webinar', 'format' => 'online', 'access' => 'members',
            'summary' => 'Cleaning survey data in R.', 'starts_at' => '2027-01-20 14:00', 'ends_at' => '2027-01-20 16:00',
            'member_price' => 0, 'cpd_hours' => 2, 'online_link' => 'https://meet.example.test/secret-room', ...$attributes,
        ]);
        $event->forceFill(['slug' => Event::uniqueSlug($event->title, CarbonImmutable::parse($event->starts_at)), 'status' => EventStatus::Published, 'published_at' => now()])->save();

        return $event;
    }

    public function test_the_list_leads_with_the_next_event_and_filters_by_format_kind_and_chapter(): void
    {
        $lagos = State::query()->where('slug', 'lagos')->value('id');
        $this->event(['title' => 'Data cleaning webinar']);
        $this->event(['title' => 'Proposal writing workshop', 'kind' => 'workshop', 'format' => 'in_person', 'access' => 'open', 'public_price' => 15000, 'member_price' => 10000,
            'venue' => 'Yaba', 'state_id' => $lagos, 'online_link' => null, 'capacity' => 30, 'starts_at' => '2027-02-10 10:00', 'ends_at' => '2027-02-10 16:00']);
        $cancelled = $this->event(['title' => 'Ethics forum', 'kind' => 'forum', 'starts_at' => '2027-01-05 10:00', 'ends_at' => '2027-01-05 12:00']);
        $cancelled->forceFill(['status' => EventStatus::Cancelled, 'cancelled_at' => now()])->save();

        // The soonest event going ahead leads, even with a cancelled one before it; the rest go by month.
        $this->get(route('events.index'))->assertOk()
            ->assertViewHas('next', fn (?Event $event) => $event?->title === 'Data cleaning webinar')
            ->assertViewHas('months', fn ($months) => $months->keys()->all() === ['January 2027', 'February 2027'])
            ->assertSee('30 places left')
            ->assertSee('Cancelled');

        $titles = fn (array $query) => (function () use ($query) {
            $view = $this->get(route('events.index', $query));

            return collect([$view->viewData('next')])->filter()->merge($view->viewData('months')->flatten())->pluck('title')->all();
        })();

        $this->assertSame(['Data cleaning webinar', 'Ethics forum'], $titles(['format' => 'online']));
        $this->assertSame(['Proposal writing workshop'], $titles(['format' => 'in_person']));
        $this->assertSame(['Proposal writing workshop'], $titles(['kind' => 'workshop']));
        $this->assertSame(['Proposal writing workshop'], $titles(['chapter' => $lagos]));
        $this->get(route('events.index', ['kind' => 'webinar', 'format' => 'in_person']))->assertSee('Nothing coming up matches.')->assertSee('Showing webinars in person.');
    }

    public function test_an_event_goes_into_a_calendar_without_its_online_link(): void
    {
        $event = $this->event(['title' => 'Data cleaning, in R; with care']);

        $response = $this->get(route('events.calendar', $event->slug))->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8');
        $body = (string) $response->getContent();
        $this->assertStringContainsString("SUMMARY:Data cleaning\\, in R\\; with care\r\n", $body);
        // 2:00 pm in Lagos is 1:00 pm UTC.
        $this->assertStringContainsString('DTSTART:20270120T130000Z', $body);
        $this->assertStringNotContainsString('meet.example.test', $body);
        foreach (explode("\r\n", $body) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line));
        }

        // Not for events that are over or cancelled.
        $this->travelTo(CarbonImmutable::parse('2027-01-21 10:00', 'Africa/Lagos'));
        $this->get(route('events.calendar', $event->slug))->assertNotFound();
    }

    public function test_the_event_page_shows_directions_for_a_venue_and_places_left(): void
    {
        $event = $this->event(['format' => 'in_person', 'access' => 'open', 'public_price' => 5000, 'venue' => 'Yaba Tech', 'online_link' => null,
            'state_id' => State::query()->where('slug', 'lagos')->value('id'), 'capacity' => 25]);

        $this->get(route('events.show', $event->slug))->assertOk()
            ->assertSee('https://www.google.com/maps/search/?api=1&amp;query=Yaba%20Tech%2C%20Lagos%2C%20Nigeria', false)
            ->assertSee('25 in all, 25 left')
            ->assertSee('Add to calendar');
    }

    public function test_the_staff_list_shows_sign_ups_timing_attendance_and_searches(): void
    {
        $staff = $this->staff();
        $event = $this->event(['title' => 'Proposal clinic', 'capacity' => 10, 'starts_at' => '2026-12-07 10:00', 'ends_at' => '2026-12-07 16:00']);
        foreach (range(1, 9) as $i) {
            $registration = new EventRegistration(['event_id' => $event->id, 'user_id' => User::factory()->create()->id, 'rate' => 'member', 'price' => 0]);
            $registration->forceFill(['status' => $i <= 7 ? 'confirmed' : 'awaiting_payment', 'confirmed_at' => $i <= 7 ? now() : null])->save();
        }
        $this->event(['title' => 'Data cleaning webinar']);

        $this->actingAs($staff)->get(route('admin.events.index', ['search' => 'clinic']))->assertInertia(fn (Assert $page) => $page
            ->has('events.data', 1)
            ->where('search', 'clinic')
            ->where('events.data.0.placed', 7)
            ->where('events.data.0.awaiting', 2)
            ->where('events.data.0.days', 6)
            ->where('events.data.0.place', 'Online')
            ->where('events.data.0.registrations_url', route('admin.events.registrations', $event)));

        // After it: how many of those confirmed attended.
        EventRegistration::query()->where('event_id', $event->id)->where('status', 'confirmed')->limit(3)->update(['attended_at' => now()]);
        $this->travelTo(CarbonImmutable::parse('2026-12-08 10:00', 'Africa/Lagos'));
        $this->get(route('admin.events.index', ['show' => 'past']))->assertInertia(fn (Assert $page) => $page
            ->where('events.data.0.attended', 3)
            ->where('events.data.0.days', -1));
    }

    public function test_staff_create_a_draft_then_publish_it(): void
    {
        $staff = $this->staff();

        $this->actingAs($staff)->post(route('admin.events.store'), $this->form())->assertSessionHasNoErrors();
        $event = Event::query()->sole();

        $this->assertSame(EventStatus::Draft, $event->status);
        $this->assertSame('writing-a-research-proposal-feb-2027', $event->slug);
        $this->assertSame('5.5', $event->cpd_hours);
        $this->assertSame('Sat 13 Feb 2027, 10:00 am to 4:00 pm', $event->whenLabel());
        $this->assertSame('₦10,000 for members, ₦15,000 for everyone else', $event->priceLabel());

        // Drafts are staff-only.
        $this->get(route('events.show', $event->slug))->assertNotFound();
        $this->get(route('events.index'))->assertDontSee('Writing a research proposal');

        $this->actingAs($staff)->post(route('admin.events.publish', $event))->assertRedirect(route('admin.events.edit', $event));
        $this->assertTrue($event->refresh()->isPublished());

        $this->get(route('events.index'))->assertOk()->assertSee('Writing a research proposal')->assertSee('5.5 CPD hours');
        $this->get(route('events.show', $event->slug))->assertOk()
            ->assertSee('Afternoon: budgets and ethics.')
            ->assertSee('OASIS Secretariat, Wuse 2, and online')
            ->assertDontSee('meet.example.test');
    }

    public function test_the_form_checks_what_each_kind_of_event_needs(): void
    {
        $staff = $this->staff();

        $this->actingAs($staff)->post(route('admin.events.store'), $this->form([
            'venue' => '', 'ends_at' => '2027-02-13T09:00', 'public_price' => '5000', 'online_link' => 'http://plain.example.test', 'cpd_hours' => '1.25',
        ]))->assertSessionHasErrors(['venue', 'ends_at', 'public_price', 'online_link', 'cpd_hours']);

        // Online needs no venue; members-only needs no public price, and any given is dropped.
        $this->actingAs($staff)->post(route('admin.events.store'), $this->form([
            'format' => 'online', 'venue' => 'Ignored', 'access' => 'members', 'public_price' => '',
        ]))->assertSessionHasNoErrors();
        $event = Event::query()->sole();
        $this->assertNull($event->venue);
        $this->assertNull($event->public_price);
        $this->assertSame('₦10,000 for members', $event->priceLabel());
    }

    public function test_only_members_staff_manage_events(): void
    {
        $this->actingAs(User::factory()->create())->get(route('admin.events.index'))->assertForbidden();
        $this->actingAs($this->staff(UserRole::Editor))->get(route('admin.events.index'))->assertForbidden();

        $this->event();
        $this->actingAs($this->staff())->get(route('admin.events.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/events/index')
                ->where('counts.upcoming', 1)
                ->where('events.data.0.title', 'Data cleaning webinar'));
    }

    public function test_a_cancelled_event_says_why_and_cannot_be_edited(): void
    {
        $staff = $this->staff();
        $event = $this->event();

        $this->actingAs($staff)->post(route('admin.events.cancel', $event), ['cancel_reason' => ''])->assertSessionHasErrors('cancel_reason');
        $this->actingAs($staff)->post(route('admin.events.cancel', $event), ['cancel_reason' => 'The speaker is unwell; a new date follows.'])
            ->assertSessionHasNoErrors();

        $this->assertTrue($event->refresh()->isCancelled());
        $this->get(route('events.show', $event->slug))->assertOk()->assertSee('This event is cancelled')->assertSee('The speaker is unwell');
        $this->actingAs($staff)->put(route('admin.events.update', $event), $this->form())->assertForbidden();
        $this->actingAs($staff)->delete(route('admin.events.destroy', $event))->assertForbidden();
    }

    public function test_an_event_that_has_ended_moves_to_the_past(): void
    {
        $event = $this->event(['state_id' => State::query()->value('id')]);
        $this->travelTo(CarbonImmutable::parse('2027-01-21 09:00', 'Africa/Lagos'));

        $this->get(route('events.index'))->assertSee('In the past year')->assertSee('Data cleaning webinar');
        $this->get(route('events.show', $event->slug))->assertSee('This event has taken place')->assertDontSee('Registration opens');
        $this->actingAs($this->staff())->get(route('admin.events.index', ['show' => 'past']))
            ->assertInertia(fn (Assert $page) => $page->where('counts.past', 1)->where('counts.upcoming', 0));
    }

    public function test_slugs_stay_unique(): void
    {
        $this->assertSame('data-cleaning-webinar-jan-2027', $this->event()->slug);
        $this->assertSame('data-cleaning-webinar-jan-2027-2', $this->event()->slug);
    }
}
