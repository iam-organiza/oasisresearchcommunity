<?php

namespace Tests\Feature\Services;

use App\Account\Account;
use App\Enums\Account\ChargeKind;
use App\Enums\Account\PaymentMethod;
use App\Enums\Membership\Grade;
use App\Enums\Services\RequestStatus;
use App\Enums\UserRole;
use App\Models\Charge;
use App\Models\Membership;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Notifications\Services\ServiceCompleted;
use App\Notifications\Services\ServiceDeclined;
use App\Notifications\Services\ServiceQuoteAccepted;
use App\Notifications\Services\ServiceQuoted;
use App\Notifications\Services\ServiceRequested;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Service requests at member rates (phase 4, P4-3).
 */
class ServiceRequestTest extends TestCase
{
    use RefreshDatabase;

    private const DETAILS = 'I have forty printed survey reports from 2015 to 2020 that I need turned into searchable files.';

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00', 'Africa/Lagos'));
    }

    private function registrar(): User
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

    private function ask(User $member): ServiceRequest
    {
        $this->actingAs($member)->post(route('membership.services.store'), [
            'service' => 'digitisation', 'details' => self::DETAILS, 'needed_by' => '2027-01-15',
        ])->assertSessionHasNoErrors();

        return ServiceRequest::query()->latest('id')->firstOrFail();
    }

    public function test_the_full_journey_from_request_to_completed(): void
    {
        $registrar = $this->registrar();
        $member = $this->member();

        $request = $this->ask($member);
        $this->assertSame(RequestStatus::Sent, $request->status);
        $this->assertSame('SR-0001', $request->reference());
        Notification::assertSentTo($registrar, ServiceRequested::class);

        $this->actingAs($registrar)->get(route('admin.service-requests.index'))->assertInertia(fn (Assert $page) => $page
            ->component('admin/service-requests/index')
            ->where('counts.to_quote', 1)
            ->where('items.data.0.days', 0)
            ->where('items.data.0.due_in', (int) today()->diffInDays(CarbonImmutable::parse('2027-01-15'), false))
            ->where('items.data.0.summary', fn ($summary) => str_starts_with($summary, substr(self::DETAILS, 0, 20)))
            ->where('stale_after', 7)
            ->where('due_soon', 7));
        foreach (['SR-0001', 'sr1', $member->last_name] as $term) {
            $this->actingAs($registrar)->get(route('admin.service-requests.index', ['search' => $term]))
                ->assertInertia(fn (Assert $page) => $page->has('items.data', 1));
        }
        $this->actingAs($registrar)->get(route('admin.service-requests.index', ['search' => 'SR-0002']))
            ->assertInertia(fn (Assert $page) => $page->has('items.data', 0));

        // The Registrar quotes at the member rate.
        $this->actingAs($registrar)->post(route('admin.service-requests.quote', $request), ['quote_amount' => '', 'quote_note' => ''])
            ->assertSessionHasErrors(['quote_amount', 'quote_note']);
        $this->actingAs($registrar)->post(route('admin.service-requests.quote', $request), [
            'quote_amount' => 60000, 'quote_note' => 'Scanning and text recognition of all forty reports, ready in two weeks.',
        ])->assertSessionHasNoErrors();
        $this->assertSame(RequestStatus::Quoted, $request->refresh()->status);
        Notification::assertSentTo($member, ServiceQuoted::class);

        // The member accepts: the fee goes on their account.
        $this->actingAs($member)->post(route('membership.services.accept', $request))->assertRedirect(route('membership.account'));
        $request->refresh();
        $this->assertSame(RequestStatus::Accepted, $request->status);
        $charge = Charge::query()->findOrFail($request->charge_id);
        $this->assertSame(ChargeKind::Service, $charge->kind);
        $this->assertSame(60000, $charge->amount);
        $this->assertSame('Service: Digitisation (SR-0001)', $charge->label());
        Notification::assertSentTo($registrar, ServiceQuoteAccepted::class);
        $this->actingAs($registrar)->get(route('admin.service-requests.index', ['show' => 'to_pay']))
            ->assertInertia(fn (Assert $page) => $page->where('items.data.0.balance', 60000)->where('items.data.0.days', 0));

        // Paid by bank transfer: in progress. Voiding the payment puts it back.
        $payment = Account::recordPayment($charge, 60000, PaymentMethod::BankTransfer, CarbonImmutable::now(), $registrar);
        $this->assertSame(RequestStatus::InProgress, $request->refresh()->status);
        Account::voidPayment($payment, 'Recorded twice.', $registrar);
        $this->assertSame(RequestStatus::Accepted, $request->refresh()->status);
        Account::recordPayment($charge->refresh(), 60000, PaymentMethod::BankTransfer, CarbonImmutable::now(), $registrar);
        $this->assertSame(RequestStatus::InProgress, $request->refresh()->status);

        $this->actingAs($registrar)->post(route('admin.service-requests.complete', $request), ['completion_note' => 'The files are in the shared folder we emailed you.'])
            ->assertSessionHasNoErrors();
        $this->assertSame(RequestStatus::Completed, $request->refresh()->status);
        Notification::assertSentTo($member, ServiceCompleted::class);
        $this->actingAs($registrar)->get(route('admin.service-requests.show', $request))->assertInertia(fn (Assert $page) => $page
            ->component('admin/service-requests/show')
            ->where('item.timeline.0.label', 'Sent by the member')
            ->where('item.timeline.1.label', 'Quoted ₦60,000')
            ->where('item.timeline.2.label', 'Quote accepted')
            // The voided payment is left out; only the one that stands shows.
            ->where('item.timeline.3.label', 'Paid ₦60,000')
            ->where('item.timeline.4.label', 'Completed')
            ->where('item.timeline.4.detail', 'The files are in the shared folder we emailed you.')
            ->has('item.timeline', 5)
            ->has('others', 0)
            ->has('recent_quotes', 0));

        // A second request from the same member sees the first as a price to compare and in their history.
        $second = $this->ask($member);
        $this->actingAs($registrar)->get(route('admin.service-requests.show', $second))->assertInertia(fn (Assert $page) => $page
            ->where('item.timeline.1.label', 'Quote')
            ->where('item.timeline.1.done', false)
            ->where('item.days', 0)
            ->where('others.0.reference', 'SR-0001')
            ->where('recent_quotes.0.quote', 60000));

        $this->actingAs($registrar)->get(route('admin.service-requests.index', ['show' => 'closed']))
            ->assertInertia(fn (Assert $page) => $page->where('items.data.0.note', 'The files are in the shared folder we emailed you.')
                ->where('items.data.0.due_in', null)
                ->where('items.data.0.closed', today()->format('j M Y')));

        $this->actingAs($member)->get(route('membership.services.index'))->assertInertia(fn (Assert $page) => $page
            ->component('membership/services')
            ->where('requests.0.status', 'completed')
            ->where('requests.0.completion_note', 'The files are in the shared folder we emailed you.')
            ->where('requests.0.quoted', $request->quoted_at?->format('j M'))
            ->where('requests.0.paid', today()->format('j M'))
            ->where('requests.0.done', $request->completed_at?->format('j M Y')));
    }

    public function test_a_member_can_withdraw_or_turn_down_the_quote(): void
    {
        $registrar = $this->registrar();
        $member = $this->member();

        $first = $this->ask($member);
        $this->actingAs($member)->post(route('membership.services.withdraw', $first));
        $this->assertSame(RequestStatus::Withdrawn, $first->refresh()->status);

        $second = $this->ask($member);
        $this->actingAs($registrar)->post(route('admin.service-requests.quote', $second), ['quote_amount' => 20000, 'quote_note' => 'A new logo and letterhead.']);
        $this->actingAs($member)->post(route('membership.services.withdraw', $second));
        $this->assertSame(RequestStatus::Withdrawn, $second->refresh()->status);
        $this->assertNull($second->charge_id);
        $this->assertSame(0, Charge::query()->where('kind', ChargeKind::Service->value)->count());
    }

    public function test_declining_an_accepted_request_takes_the_unpaid_fee_off(): void
    {
        $registrar = $this->registrar();
        $member = $this->member();
        $request = $this->ask($member);
        $this->actingAs($registrar)->post(route('admin.service-requests.quote', $request), ['quote_amount' => 30000, 'quote_note' => 'Two weeks.']);
        $this->actingAs($member)->post(route('membership.services.accept', $request));

        $this->actingAs($registrar)->post(route('admin.service-requests.decline', $request), ['decline_reason' => 'Our scanner is out of service until March.'])
            ->assertSessionHasNoErrors();

        $request->refresh();
        $this->assertSame(RequestStatus::Declined, $request->status);
        $this->assertTrue($request->charge?->isCancelled());
        Notification::assertSentTo($member, ServiceDeclined::class);
    }

    public function test_a_paid_request_cannot_be_declined_and_only_paid_ones_complete(): void
    {
        $registrar = $this->registrar();
        $member = $this->member();
        $request = $this->ask($member);

        $this->actingAs($registrar)->post(route('admin.service-requests.complete', $request), ['completion_note' => 'Done.'])
            ->assertSessionHasErrors('completion_note');

        $this->actingAs($registrar)->post(route('admin.service-requests.quote', $request), ['quote_amount' => 30000, 'quote_note' => 'Two weeks.']);
        $this->actingAs($member)->post(route('membership.services.accept', $request));
        Account::recordPayment($request->refresh()->charge, 30000, PaymentMethod::BankTransfer, CarbonImmutable::now(), $registrar);

        $this->actingAs($registrar)->post(route('admin.service-requests.decline', $request), ['decline_reason' => 'No.'])
            ->assertSessionHasErrors('decline_reason');
        $this->assertSame(RequestStatus::InProgress, $request->refresh()->status);
    }

    public function test_only_current_members_ask_and_only_for_their_own_requests(): void
    {
        $outsider = User::factory()->create();
        $this->actingAs($outsider)->get(route('membership.services.index'))->assertRedirect(route('membership.show'));
        $this->actingAs($outsider)->post(route('membership.services.store'), ['service' => 'consulting', 'details' => self::DETAILS])
            ->assertSessionHasErrors('details');

        $member = $this->member();
        $this->actingAs($member)->post(route('membership.services.store'), ['service' => 'consulting', 'details' => 'Short.'])
            ->assertSessionHasErrors('details');
        $request = $this->ask($member);

        $this->actingAs($this->member())->post(route('membership.services.withdraw', $request))->assertNotFound();
        $this->actingAs($member)->get(route('admin.service-requests.index'))->assertForbidden();
    }
}
