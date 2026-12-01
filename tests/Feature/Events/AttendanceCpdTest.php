<?php

namespace Tests\Feature\Events;

use App\Account\Account;
use App\Enums\Account\PaymentMethod;
use App\Enums\Events\EventStatus;
use App\Enums\Membership\ApplicationStatus;
use App\Enums\Membership\Grade;
use App\Enums\UserRole;
use App\Membership\EventRegistrations;
use App\Models\CpdEntry;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Membership;
use App\Models\MembershipApplication;
use App\Models\UpgradeRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Attendance, certificates and CPD (phase 3, P3-3).
 */
class AttendanceCpdTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00', 'Africa/Lagos'));
    }

    private function staff(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => UserRole::Registrar])->save();

        return $user;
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
            'title' => 'Data cleaning webinar', 'kind' => 'webinar', 'format' => 'online', 'access' => 'open',
            'summary' => 'Cleaning survey data in R.', 'starts_at' => '2026-12-10 14:00', 'ends_at' => '2026-12-10 17:00',
            'member_price' => 0, 'public_price' => 0, 'cpd_hours' => 3, ...$attributes,
        ]);
        $event->forceFill(['slug' => Event::uniqueSlug($event->title, CarbonImmutable::parse($event->starts_at)), 'status' => EventStatus::Published, 'published_at' => now()])->save();

        return $event;
    }

    private function place(Event $event, User $user): EventRegistration
    {
        return EventRegistrations::register($event, $user);
    }

    public function test_staff_mark_attendance_once_the_event_has_started(): void
    {
        $staff = $this->staff();
        $member = $this->member();
        $event = $this->event();
        $place = $this->place($event, $member);

        $this->actingAs($staff)->post(route('admin.events.attendance', [$event, $place]), ['attended' => true])
            ->assertSessionHasErrors('attendance');
        $this->assertFalse($place->refresh()->hasAttended());

        $this->travelTo(CarbonImmutable::parse('2026-12-10 15:00', 'Africa/Lagos'));
        $this->actingAs($staff)->post(route('admin.events.attendance', [$event, $place]), ['attended' => true])->assertSessionHasNoErrors();
        $place->refresh();
        $this->assertTrue($place->hasAttended());
        $code = $place->certificate_code;
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{10}$/', (string) $code);

        // Unticking and ticking again keeps the certificate's code.
        $this->actingAs($staff)->post(route('admin.events.attendance', [$event, $place]), ['attended' => false]);
        $this->assertFalse($place->refresh()->hasAttended());
        $this->actingAs($staff)->post(route('admin.events.attendance', [$event, $place]), ['attended' => true]);
        $this->assertSame($code, $place->refresh()->certificate_code);

        $this->actingAs($staff)->get(route('admin.events.registrations', $event))->assertInertia(fn (Assert $page) => $page
            ->where('event.can_mark', true)
            ->where('event.attended', 1)
            ->where('registrations.0.attended', true));
    }

    public function test_everyone_with_a_confirmed_place_can_be_marked_at_once(): void
    {
        $event = $this->event(['member_price' => 5000, 'public_price' => 5000]);
        $paid = User::factory()->create();
        $unpaid = User::factory()->create();
        Account::recordPayment($this->place($event, $paid)->charge, 5000, PaymentMethod::BankTransfer, CarbonImmutable::now(), null);
        $this->place($event, $unpaid);

        $this->travelTo(CarbonImmutable::parse('2026-12-10 18:00', 'Africa/Lagos'));
        $this->actingAs($this->staff())->post(route('admin.events.attendance.everyone', $event))->assertSessionHasNoErrors();

        $this->assertNotNull(EventRegistration::query()->where('user_id', $paid->id)->value('attended_at'));
        $this->assertNull(EventRegistration::query()->where('user_id', $unpaid->id)->value('attended_at'));
    }

    public function test_the_certificate_is_the_attendees_own_and_its_check_is_public(): void
    {
        $member = $this->member();
        $event = $this->event();
        $place = $this->place($event, $member);

        // Not attended (yet): no certificate.
        $this->actingAs($member)->get(route('membership.events.certificate', $place))->assertNotFound();

        $this->travelTo(CarbonImmutable::parse('2026-12-10 18:00', 'Africa/Lagos'));
        $this->actingAs($this->staff())->post(route('admin.events.attendance', [$event, $place]), ['attended' => true]);
        $place->refresh();

        $this->actingAs($member)->get(route('membership.events.certificate', $place))->assertOk()
            ->assertSee('Certificate of Attendance')->assertSee($member->name)->assertSee('3 CPD hours')->assertSee('<svg', false)
            // The check link to copy, LinkedIn's add-a-certification form, and the CPD links.
            ->assertSee('value="'.route('events.certificates.check', $place->certificate_code).'"', false)
            ->assertSee('https://www.linkedin.com/profile/add?startTask=CERTIFICATION_NAME', false)
            ->assertSee('certId='.$place->certificate_code, false)
            ->assertSee(route('membership.cpd.statement', ['year' => 2026]), false);
        $this->actingAs(User::factory()->create())->get(route('membership.events.certificate', $place))->assertNotFound();

        auth()->logout();
        $this->get(route('events.certificates.check', $place->certificate_code))->assertOk()
            ->assertSee('Genuine certificate')->assertSee($member->name)->assertSee('Data cleaning webinar');
        $this->get(route('events.certificates.check', 'ABCDEFGHJK'))->assertNotFound()->assertSee('No certificate found')->assertSee('ABCDEFGHJK');
        $this->get(route('events.certificates.check', strtolower((string) $place->certificate_code)))->assertOk()->assertSee('Genuine certificate')->assertSee('Checked ');

        // The code box: any case, spaces and dashes go straight to the check; anything else is explained.
        $this->get(route('events.certificates.form'))->assertOk()->assertSee('Check an attendance certificate');
        $spaced = strtolower(substr((string) $place->certificate_code, 0, 4).' '.substr((string) $place->certificate_code, 4, 3).'-'.substr((string) $place->certificate_code, 7));
        $this->get(route('events.certificates.form', ['code' => $spaced]))->assertRedirect(route('events.certificates.check', $place->certificate_code));
        $this->get(route('events.certificates.form', ['code' => 'abc']))->assertRedirect(route('events.certificates.form'))->assertSessionHasErrors('code');
    }

    public function test_attending_an_induction_event_fills_in_the_application_step(): void
    {
        $applicant = User::factory()->create();
        $application = MembershipApplication::query()->forceCreate(['user_id' => $applicant->id, 'status' => ApplicationStatus::Draft, 'induction_status' => 'will_attend']);
        $event = $this->event(['title' => "Researchers' Interactive Forum", 'kind' => 'forum']);
        $place = $this->place($event, $applicant);

        $this->travelTo(CarbonImmutable::parse('2026-12-10 18:00', 'Africa/Lagos'));
        $this->actingAs($this->staff())->post(route('admin.events.attendance', [$event, $place]), ['attended' => true]);

        $application->refresh();
        $this->assertSame('forum', $application->induction_event?->value);
        $this->assertSame('attended', $application->induction_status);
        $this->assertSame('2026-12-10', $application->induction_attended_on?->toDateString());
    }

    public function test_the_cpd_record_has_verified_events_and_self_recorded_activities(): void
    {
        $member = $this->member();
        $event = $this->event();
        $place = $this->place($event, $member);
        $this->travelTo(CarbonImmutable::parse('2026-12-10 18:00', 'Africa/Lagos'));
        $this->actingAs($this->staff())->post(route('admin.events.attendance', [$event, $place]), ['attended' => true]);

        $this->actingAs($member)->post(route('membership.cpd.store'), [
            'title' => 'Systematic reviews short course', 'provider' => 'University of Abuja',
            'activity_on' => '2026-12-12', 'hours' => '6.5', 'note' => '',
        ])->assertSessionHasErrors('activity_on'); // Not yet happened.

        $this->actingAs($member)->post(route('membership.cpd.store'), [
            'title' => 'Systematic reviews short course', 'provider' => 'University of Abuja',
            'activity_on' => '2026-12-08', 'hours' => '6.5',
        ])->assertSessionHasNoErrors();
        $this->actingAs($member)->post(route('membership.cpd.store'), ['title' => 'Odd', 'activity_on' => '2026-12-08', 'hours' => '1.25'])
            ->assertSessionHasErrors('hours');

        $this->actingAs($member)->get(route('membership.cpd'))->assertInertia(fn (Assert $page) => $page
            ->component('membership/cpd')
            ->has('items', 2)
            ->where('items.0.source', 'verified')
            ->where('items.0.hours', 3)
            ->where('items.1.source', 'self')
            ->where('years.0.total', 9.5)
            ->where('years.0.verified', 3)
            ->where('statement_url', route('membership.cpd.statement')));

        // The statement: the year's activities, the verified one with its check code.
        $code = $place->refresh()->certificate_code;
        $this->assertNotNull($code);
        $this->get(route('membership.cpd.statement', ['year' => 2026]))->assertOk()
            ->assertSee('Activities in 2026')
            ->assertSee('Systematic reviews short course')
            ->assertSee('Check code '.$code)
            ->assertSee('9.5 hours');
        $this->get(route('membership.cpd.statement', ['year' => 2025]))->assertOk()->assertSee('No activities on record for 2025.');
        $this->get(route('membership.cpd.statement', ['year' => 'all']))->assertOk()->assertSee('Every activity on record');
        // Not on the register: a statement with their name and no grade or number.
        $reader = User::factory()->create(['first_name' => 'Kemi', 'last_name' => 'Adebayo']);
        $this->actingAs($reader)->get(route('membership.cpd.statement'))->assertOk()->assertSee('Kemi Adebayo')->assertDontSee('OASIS/');
        $this->actingAs($member);

        // Only their own entries can be changed.
        $entry = CpdEntry::query()->sole();
        $this->actingAs(User::factory()->create())->delete(route('membership.cpd.destroy', $entry))->assertNotFound();
        $this->actingAs($member)->put(route('membership.cpd.update', $entry), ['title' => 'Systematic reviews', 'activity_on' => '2026-12-08', 'hours' => '7'])
            ->assertSessionHasNoErrors();
        $this->assertSame('7.0', $entry->refresh()->hours);
        $this->actingAs($member)->delete(route('membership.cpd.destroy', $entry))->assertRedirect(route('membership.cpd'));
        $this->assertSame(0, CpdEntry::query()->count());

        // Open to anyone signed in since 2026-12-01: they keep a record too.
        $this->actingAs($reader)->get(route('membership.cpd'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('membership/cpd'));
        $this->actingAs($reader)->post(route('membership.cpd.store'), ['title' => 'Research ethics course', 'activity_on' => '2026-11-20', 'hours' => '3'])
            ->assertRedirect(route('membership.cpd'));
        $this->assertSame(1, CpdEntry::query()->where('user_id', $reader->id)->count());
    }

    public function test_the_registrar_sees_the_cpd_record_on_an_upgrade_request(): void
    {
        $member = $this->member();
        CpdEntry::query()->forceCreate(['user_id' => $member->id, 'title' => 'Ethics in research', 'activity_on' => '2026-11-20', 'hours' => 4]);
        $request = UpgradeRequest::query()->forceCreate([
            'user_id' => $member->id, 'membership_id' => $member->membership->id,
            'current_grade' => Grade::Member, 'requested_grade' => Grade::Fellow, 'reason' => 'Ten years of research.', 'status' => 'pending',
        ]);

        $this->actingAs($this->staff())->get(route('admin.upgrade-requests.show', $request))->assertInertia(fn (Assert $page) => $page
            ->where('cpd.items.0.title', 'Ethics in research')
            ->where('cpd.items.0.source', 'self')
            ->where('cpd.years.0.total', 4));
    }
}
