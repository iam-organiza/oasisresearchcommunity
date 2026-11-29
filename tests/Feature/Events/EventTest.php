<?php

namespace Tests\Feature\Events;

use App\Enums\Events\EventStatus;
use App\Enums\UserRole;
use App\Models\Event;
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
