<?php

namespace Tests\Feature\Account;

use App\Account\Account;
use App\Account\AccountStatement;
use App\Account\DuesPlan;
use App\Enums\Account\PaymentMethod;
use App\Enums\Account\WaiverType;
use App\Enums\Membership\Grade;
use App\Models\AccountEvent;
use App\Models\Charge;
use App\Models\Membership;
use App\Models\User;
use App\Notifications\Account\MembershipLapsed;
use App\Notifications\Account\SubscriptionDue;
use App\Notifications\Account\SubscriptionPartDue;
use App\Notifications\Account\SubscriptionPartLate;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Paying the yearly subscription in 2, 4 or 10 parts (phase 2, P2-5).
 */
class DuesPlanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00', 'Africa/Lagos'));
    }

    /** A Member (₦50,000 a year) who has just paid their induction fee; first subscription due 1 Dec 2027. */
    private function activeMember(Grade $grade = Grade::Member): Membership
    {
        $membership = Membership::query()->create([
            'user_id' => User::factory()->create()->id,
            'number' => Membership::nextNumber($grade, 2026),
            'grade' => $grade,
            'grade_since' => today()->toDateString(),
            'joined_on' => today()->toDateString(),
        ]);
        $induction = Account::addInductionFee($membership, null);
        Account::recordPayment($induction, $induction->amount, PaymentMethod::BankTransfer, CarbonImmutable::now(), null);

        return $membership->refresh();
    }

    private function subscription(Membership $membership): Charge
    {
        return Charge::query()->with('payments')->where('user_id', $membership->user_id)->where('kind', 'subscription')
            ->whereNull('cancelled_at')->orderBy('due_on')->firstOrFail();
    }

    private function pay(Charge $charge, int $amount): void
    {
        $charge->load('payments');
        Account::recordPayment($charge, $amount, PaymentMethod::BankTransfer, CarbonImmutable::now(), null);
    }

    private function day(string $date): void
    {
        $this->travelTo(CarbonImmutable::parse("{$date} 07:00", 'Africa/Lagos'));
        $this->artisan('membership:subscriptions')->assertSuccessful();
    }

    public function test_the_parts_are_equal_and_on_set_dates(): void
    {
        $membership = $this->activeMember();
        DuesPlan::choose($membership, 4, $membership->user);
        $charge = $this->subscription($membership);

        $this->assertSame(4, $charge->parts);
        $this->assertSame(
            [['2027-12-01', 12500], ['2028-03-01', 12500], ['2028-06-01', 12500], ['2028-09-01', 12500]],
            array_map(fn (array $part) => [$part['due_on']?->toDateString(), $part['amount']], $charge->instalments()),
        );

        DuesPlan::choose($membership, 10, $membership->user);
        $parts = $this->subscription($membership)->instalments();
        $this->assertCount(10, $parts);
        $this->assertSame('2028-09-01', $parts[9]['due_on']?->toDateString());
        $this->assertSame([5000], array_values(array_unique(array_column($parts, 'amount'))));

        // A waiver is shared over the parts; the odd naira goes on the first.
        DuesPlan::choose($membership, 2, $membership->user);
        Account::waive($this->subscription($membership), WaiverType::Amount, 1, 'Test', null);
        $this->assertSame([25000, 24999], array_column($this->subscription($membership)->instalments(), 'amount'));
    }

    public function test_a_member_chooses_a_plan_on_the_payments_page(): void
    {
        $membership = $this->activeMember();

        $this->actingAs($membership->user)->get(route('membership.account'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('membership/account')
                ->where('plan.parts', '1')
                ->where('plan.dues', 50000)
                ->where('plan.applies_from', '1 Dec 2027')
                ->where('plan.options.3.part', 5000));

        $this->actingAs($membership->user)->post(route('membership.payments.plan'), ['parts' => 3])
            ->assertSessionHasErrors('parts');

        $this->actingAs($membership->user)->post(route('membership.payments.plan'), ['parts' => 4])
            ->assertRedirect(route('membership.account'));

        $this->assertSame(4, $membership->refresh()->dues_parts);
        $this->assertSame(4, $this->subscription($membership)->parts);
        $this->assertTrue(AccountEvent::query()->where('action', 'plan_changed')->where('note', 'In 4 parts, every 3 months')->exists());
    }

    public function test_someone_without_an_active_membership_cannot_choose_a_plan(): void
    {
        $this->actingAs(User::factory()->create())->post(route('membership.payments.plan'), ['parts' => 4])->assertForbidden();
    }

    public function test_a_subscription_already_due_keeps_its_plan(): void
    {
        $membership = $this->activeMember();
        $this->day('2027-12-02');

        DuesPlan::choose($membership, 10, $membership->user);

        $charge = $this->subscription($membership);
        $this->assertSame(1, $charge->parts);
        $this->assertSame(10, $membership->refresh()->dues_parts);

        // Once paid, the next year's subscription comes in the chosen parts.
        $this->pay($charge, 50000);
        $this->day('2027-12-03');
        $this->day('2028-12-01');
        $next = Charge::query()->where('user_id', $membership->user_id)->whereDate('due_on', '2028-12-01')->sole();
        $this->assertSame(10, $next->parts);
    }

    public function test_each_part_has_its_own_reminders(): void
    {
        $membership = $this->activeMember();
        DuesPlan::choose($membership, 4, $membership->user);

        $this->day('2027-11-23');
        Notification::assertNotSentTo($membership->user, SubscriptionPartDue::class);

        $this->day('2027-11-24');
        Notification::assertSentToTimes($membership->user, SubscriptionPartDue::class, 1);

        // Not again on the day, and not the single-payment email.
        $this->day('2027-12-01');
        Notification::assertSentToTimes($membership->user, SubscriptionPartDue::class, 1);
        Notification::assertNotSentTo($membership->user, SubscriptionDue::class);

        // 7 days before the part's grace ends (31 Dec 2027).
        $this->day('2027-12-24');
        Notification::assertSentToTimes($membership->user, SubscriptionPartLate::class, 1);
        $this->day('2027-12-25');
        Notification::assertSentToTimes($membership->user, SubscriptionPartLate::class, 1);

        // Paying part 1 moves on to part 2, reminded a week before 1 Mar 2028.
        $this->pay($this->subscription($membership), 12500);
        $this->day('2028-02-22');
        Notification::assertSentToTimes($membership->user, SubscriptionPartDue::class, 1);
        $this->day('2028-02-23');
        Notification::assertSentToTimes($membership->user, SubscriptionPartDue::class, 2);
        Notification::assertSentTo($membership->user, SubscriptionPartDue::class, function (SubscriptionPartDue $mail) use ($membership) {
            $text = implode(' ', $mail->toMail($membership->user)->introLines);

            return str_contains($text, 'Part 2 of 4');
        });
    }

    public function test_a_member_lapses_only_when_a_part_is_30_days_late(): void
    {
        $membership = $this->activeMember();
        DuesPlan::choose($membership, 4, $membership->user);
        $this->pay($this->subscription($membership), 12500);

        // Part 1 is paid, so 1 Dec 2027 passes without trouble, even with ₦37,500 left.
        $this->day('2028-01-15');
        $this->assertTrue($membership->refresh()->isActive());

        // Part 2 was due 1 Mar 2028: 30 days' grace to 31 Mar.
        $this->day('2028-03-31');
        $this->assertTrue($membership->refresh()->isActive());
        $this->day('2028-04-01');
        $this->assertTrue($membership->refresh()->isLapsed());
        Notification::assertSentTo($membership->user, MembershipLapsed::class);

        // Paying the late part brings them back; the later parts keep their dates.
        $this->pay($this->subscription($membership), 12500);
        $this->assertTrue($membership->refresh()->isActive());
        $this->assertSame(25000, $this->subscription($membership)->balance());
    }

    public function test_the_statement_shows_only_the_parts_due(): void
    {
        $membership = $this->activeMember();
        DuesPlan::choose($membership, 4, $membership->user);

        $totals = AccountStatement::for($membership->user)['totals'];
        $this->assertSame(0, $totals['due_now']);
        $this->assertSame(['amount' => 12500, 'on' => '1 Dec 2027', 'label' => 'Subscription due 1 Dec 2027, part 1 of 4'], $totals['coming_up']);

        $this->travelTo(CarbonImmutable::parse('2028-03-02 10:00', 'Africa/Lagos'));
        $this->pay($this->subscription($membership), 5000);
        $statement = AccountStatement::for($membership->user);
        $this->assertSame(20000, $statement['totals']['due_now']);
        $this->assertSame(12500, $statement['totals']['coming_up']['amount']);
        $this->assertSame('1 Jun 2028', $statement['totals']['coming_up']['on']);

        $plan = collect($statement['charges'])->firstWhere('kind', 'subscription')['plan'];
        $this->assertSame(['Late', 'Due', 'Not due yet', 'Not due yet'], array_column($plan['instalments'], 'status'));
        $this->assertSame(['part' => 1, 'of' => 4, 'left' => 7500, 'on' => '1 Dec 2027', 'pay_by' => '31 Dec 2027'], $plan['current']);
    }
}
