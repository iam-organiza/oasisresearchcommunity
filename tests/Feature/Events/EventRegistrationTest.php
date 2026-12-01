<?php

namespace Tests\Feature\Events;

use App\Account\Account;
use App\Enums\Account\PaymentMethod;
use App\Enums\Account\WaiverType;
use App\Enums\Events\EventStatus;
use App\Enums\Events\RegistrationStatus;
use App\Enums\Membership\Grade;
use App\Enums\UserRole;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Membership;
use App\Models\User;
use App\Notifications\Events\EventCancelled;
use App\Notifications\Events\EventPlaceConfirmed;
use App\Notifications\Events\EventReminder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Registering for events and paying (phase 3, P3-2).
 */
class EventRegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00', 'Africa/Lagos'));
    }

    private function member(): User
    {
        $membership = Membership::query()->create([
            'user_id' => User::factory()->create()->id,
            'number' => Membership::nextNumber(Grade::Member, 2026),
            'grade' => Grade::Member,
            'grade_since' => today()->toDateString(),
            'joined_on' => today()->toDateString(),
        ]);
        $induction = Account::addInductionFee($membership, null);
        Account::recordPayment($induction, $induction->amount, PaymentMethod::BankTransfer, CarbonImmutable::now(), null);

        return $membership->user->refresh();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function event(array $attributes = []): Event
    {
        $event = new Event([
            'title' => 'Writing a research proposal', 'kind' => 'workshop', 'format' => 'hybrid', 'access' => 'open',
            'summary' => 'A one-day workshop.', 'starts_at' => '2027-02-13 10:00', 'ends_at' => '2027-02-13 16:00',
            'venue' => 'OASIS Secretariat', 'member_price' => 10000, 'public_price' => 15000, 'cpd_hours' => 5,
            'online_link' => 'https://meet.example.test/proposal', ...$attributes,
        ]);
        $event->forceFill(['slug' => Event::uniqueSlug($event->title, CarbonImmutable::parse($event->starts_at)), 'status' => EventStatus::Published, 'published_at' => now()])->save();

        return $event;
    }

    private function registration(Event $event, User $user): EventRegistration
    {
        return EventRegistration::query()->where('event_id', $event->id)->where('user_id', $user->id)->sole();
    }

    public function test_a_member_pays_the_member_price_and_is_confirmed_once_paid(): void
    {
        $member = $this->member();
        $event = $this->event();

        $this->actingAs($member)->get(route('events.show', $event->slug))->assertSee('Register and pay ₦10,000')->assertSee('(member price)');
        $this->actingAs($member)->post(route('events.register', $event->slug))->assertRedirect(route('membership.account'));

        $registration = $this->registration($event, $member);
        $this->assertSame(RegistrationStatus::AwaitingPayment, $registration->status);
        $this->assertSame(10000, $registration->charge->amount);
        $this->assertSame('Event: Writing a research proposal', $registration->charge->label());
        $this->assertSame(0, $event->placesTaken());

        // Not confirmed yet: no link on My events, and the event page says to pay.
        $this->actingAs($member)->get(route('events.show', $event->slug))->assertSee('Pay ₦10,000');
        $this->actingAs($member)->get(route('membership.events'))->assertInertia(fn (Assert $page) => $page
            ->component('membership/events')
            ->where('upcoming.0.status', 'awaiting_payment')
            ->where('upcoming.0.online_link', null));
        Notification::assertNotSentTo($member, EventPlaceConfirmed::class);

        // The Registrar records a bank transfer: the place is confirmed and the link sent.
        Account::recordPayment($registration->charge, 10000, PaymentMethod::BankTransfer, CarbonImmutable::now(), null);
        $this->assertTrue($registration->refresh()->isConfirmed());
        $this->assertSame(1, $event->placesTaken());
        Notification::assertSentTo($member, EventPlaceConfirmed::class, function (EventPlaceConfirmed $mail) use ($member) {
            return str_contains(json_encode($mail->toMail($member)->viewData) ?: '', 'meet.example.test');
        });
        $this->actingAs($member)->get(route('membership.events'))->assertInertia(fn (Assert $page) => $page
            ->where('upcoming.0.status', 'confirmed')
            ->where('upcoming.0.online_link', 'https://meet.example.test/proposal')
            // What the "Next up" band needs: how soon, the calendar file and the CPD hours.
            ->where('upcoming.0.days', (int) now()->startOfDay()->diffInDays($event->starts_at->startOfDay(), absolute: false))
            ->where('upcoming.0.calendar_url', route('events.calendar', $event->slug))
            ->where('upcoming.0.cpd_hours', fn ($hours) => (float) $hours === (float) $event->cpd_hours)
            ->where('cpd_url', route('membership.cpd')));

        // Registering again hands back the same place.
        $this->actingAs($member)->get(route('events.show', $event->slug))->assertSee('Your place is confirmed');
        $this->assertSame(1, EventRegistration::query()->count());
    }

    public function test_others_pay_the_public_price_and_members_only_events_turn_them_away(): void
    {
        $visitor = User::factory()->create();
        $open = $this->event();
        $closed = $this->event(['title' => 'Members forum', 'access' => 'members', 'public_price' => null]);

        $this->actingAs($visitor)->post(route('events.register', $open->slug));
        $this->assertSame(15000, $this->registration($open, $visitor)->price);
        $this->assertSame('public', $this->registration($open, $visitor)->rate);

        $this->actingAs($visitor)->get(route('events.show', $closed->slug))->assertSee('This event is for current OASIS members.');
        $this->actingAs($visitor)->post(route('events.register', $closed->slug))->assertSessionHasErrors('register');
        $this->assertSame(0, $closed->registrations()->count());

        // Signed out: sign in first, then back to the register box.
        auth()->logout();
        $this->get(route('events.show', $open->slug))->assertSee('Sign in to register');
        $this->get(route('events.register.start', $open->slug))->assertRedirect(route('login'));
        // Back from the (Inertia) sign-in form: a full page load of the event page.
        $this->actingAs($visitor)->get(route('events.register.start', $open->slug), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
        ])
            ->assertStatus(409)->assertHeader('X-Inertia-Location', route('events.show', $open->slug).'#register');
    }

    public function test_a_free_place_is_confirmed_at_once(): void
    {
        $member = $this->member();
        $event = $this->event(['access' => 'members', 'member_price' => 0, 'public_price' => null, 'format' => 'online', 'venue' => null]);

        $this->actingAs($member)->post(route('events.register', $event->slug))->assertRedirect(route('membership.events'));

        $this->assertTrue($this->registration($event, $member)->isConfirmed());
        $this->assertNull($this->registration($event, $member)->charge_id);
        Notification::assertSentTo($member, EventPlaceConfirmed::class);
    }

    public function test_places_count_once_paid_and_a_full_event_takes_no_more(): void
    {
        $event = $this->event(['capacity' => 1]);
        $first = User::factory()->create();
        $second = User::factory()->create();

        $this->actingAs($first)->post(route('events.register', $event->slug));
        $this->actingAs($second)->post(route('events.register', $event->slug));
        $this->assertSame(1, $event->placesLeft());

        // A full waiver settles the charge too.
        Account::waive($this->registration($event, $first)->charge, WaiverType::Full, null, 'Speaker.', null);
        $this->assertSame(0, $event->placesLeft());

        $third = User::factory()->create();
        $this->actingAs($third)->get(route('events.show', $event->slug))->assertSee('This event is fully booked.');
        $this->actingAs($third)->post(route('events.register', $event->slug))->assertSessionHasErrors('register');

        // The one still waiting to pay can withdraw, which cancels the fee.
        $waiting = $this->registration($event, $second);
        $this->actingAs($second)->delete(route('membership.events.withdraw', $waiting))->assertRedirect(route('membership.events'));
        $this->assertSame(RegistrationStatus::Withdrawn, $waiting->refresh()->status);
        $this->assertTrue($waiting->charge->refresh()->isCancelled());

        // A paid place is not withdrawn online, and nobody else's can be touched.
        $this->actingAs($first)->delete(route('membership.events.withdraw', $this->registration($event, $first)))->assertSessionHasErrors('withdraw');
        $this->actingAs($third)->delete(route('membership.events.withdraw', $this->registration($event, $first)))->assertNotFound();
    }

    public function test_cancelling_an_event_tells_people_with_a_place_and_clears_unpaid_ones(): void
    {
        $staff = User::factory()->create();
        $staff->forceFill(['role' => UserRole::Registrar])->save();
        $event = $this->event();
        $paid = User::factory()->create();
        $unpaid = User::factory()->create();

        $this->actingAs($paid)->post(route('events.register', $event->slug));
        $this->actingAs($unpaid)->post(route('events.register', $event->slug));
        Account::recordPayment($this->registration($event, $paid)->charge, 15000, PaymentMethod::BankTransfer, CarbonImmutable::now(), null);

        $this->actingAs($staff)->post(route('admin.events.cancel', $event), ['cancel_reason' => 'The venue flooded.'])->assertSessionHasNoErrors();

        Notification::assertSentTo($paid, EventCancelled::class);
        Notification::assertNotSentTo($unpaid, EventCancelled::class);
        $this->assertSame(RegistrationStatus::Withdrawn, $this->registration($event, $unpaid)->status);
        $this->assertTrue($this->registration($event, $unpaid)->charge->isCancelled());
        // The paid place stays for the Registrar to refund.
        $this->assertTrue($this->registration($event, $paid)->isConfirmed());

        $this->actingAs($staff)->get(route('admin.events.registrations', $event))->assertInertia(fn (Assert $page) => $page
            ->component('admin/events/registrations')
            ->where('counts.confirmed', 1)
            ->where('counts.withdrawn', 1)
            ->where('registrations.0.paid', '₦15,000'));
    }

    public function test_the_day_before_reminder_goes_once_to_confirmed_places(): void
    {
        $event = $this->event(['member_price' => 0, 'public_price' => 0]);
        $person = User::factory()->create();
        $this->actingAs($person)->post(route('events.register', $event->slug));

        $this->travelTo(CarbonImmutable::parse('2027-02-11 08:00', 'Africa/Lagos'));
        $this->artisan('events:remind')->assertSuccessful();
        Notification::assertNotSentTo($person, EventReminder::class);

        $this->travelTo(CarbonImmutable::parse('2027-02-12 08:00', 'Africa/Lagos'));
        $this->artisan('events:remind')->assertSuccessful();
        $this->artisan('events:remind')->assertSuccessful();
        Notification::assertSentToTimes($person, EventReminder::class, 1);
    }

    public function test_staff_get_the_list_a_to_z_with_what_is_owed_and_can_download_it(): void
    {
        $staff = User::factory()->create();
        $staff->forceFill(['role' => UserRole::Registrar])->save();
        $event = $this->event(['member_price' => 0, 'public_price' => 0]);
        $zara = User::factory()->create(['first_name' => 'Zara', 'last_name' => 'Yusuf']);
        $ade = User::factory()->create(['first_name' => '=SUM(A1)', 'last_name' => 'Ade']);
        foreach ([$zara, $ade] as $user) {
            $this->actingAs($user)->post(route('events.register', $event->slug));
        }
        $paid = $this->event(['title' => 'Paid workshop']);
        $this->actingAs($payer = $this->member())->post(route('events.register', $paid->slug));
        $this->travel(3)->days();

        $this->actingAs($staff)->get(route('admin.events.registrations', $event))->assertInertia(fn (Assert $page) => $page
            ->where('registrations.0.sort_name', 'Ade, =SUM(A1)')
            ->where('registrations.1.sort_name', 'Yusuf, Zara')
            ->where('registrations.0.member', false)
            ->where('event.export_url', route('admin.events.registrations.export', $event)));
        $this->get(route('admin.events.registrations', ['event' => $paid, 'show' => 'awaiting_payment']))->assertInertia(fn (Assert $page) => $page
            ->where('registrations.0.days_owed', 3)
            ->where('registrations.0.owed', 10000));

        $csv = $this->get(route('admin.events.registrations.export', $event))->assertOk()->streamedContent();
        $lines = explode("\n", trim($csv));
        $this->assertCount(3, $lines);
        // A name that looks like a formula is kept as text.
        $this->assertStringStartsWith("Ade,'=SUM(A1)", $lines[1]);

        $this->get(route('admin.events.registrations.sheet', $event))->assertOk()->assertSee('Yusuf, Zara')->assertSee('2 places confirmed');

        // Staff only.
        $this->actingAs($payer)->get(route('admin.events.registrations.export', $event))->assertForbidden();
        $this->actingAs($payer)->get(route('admin.events.registrations.sheet', $event))->assertForbidden();
    }

    public function test_registration_closes_when_the_event_starts(): void
    {
        $event = $this->event();
        $this->travelTo(CarbonImmutable::parse('2027-02-13 11:00', 'Africa/Lagos'));

        $this->actingAs(User::factory()->create())->get(route('events.show', $event->slug))->assertSee('Registration has closed.');
        $this->actingAs(User::factory()->create())->post(route('events.register', $event->slug))->assertSessionHasErrors('register');
    }
}
