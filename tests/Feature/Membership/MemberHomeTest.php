<?php

namespace Tests\Feature\Membership;

use App\Account\Account;
use App\Enums\Account\ChargeKind;
use App\Enums\Membership\Grade;
use App\Models\CpdEntry;
use App\Models\Membership;
use App\Models\Opportunity;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The member home on My membership (phase 2, P2-1): where they stand, what
 * has fallen due, and what their membership gives them.
 */
class MemberHomeTest extends TestCase
{
    use RefreshDatabase;

    private function member(array $membership = []): Membership
    {
        // Given values first: + keeps the left-hand side.
        return Membership::query()->create($membership + [
            'user_id' => User::factory()->create()->id,
            'grade' => Grade::Member, 'joined_on' => '2026-01-10',
            'number' => 'OASIS/MEM/2026/0007', 'activated_at' => now(),
        ]);
    }

    public function test_a_current_member_sees_their_standing_check_link_and_the_journals_discount(): void
    {
        $member = $this->member();

        $this->actingAs($member->user)->get(route('membership.show'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('membership/show')
                ->where('membership.standing', 'current')
                ->where('membership.due_now', null)
                ->where('membership.verify_url', $member->verifyUrl())
                ->where('membership.journals.url', 'https://www.oasisjournals.org')
                ->where('membership.journals.discount', 50));
    }

    public function test_the_benefit_tiles_get_live_figures(): void
    {
        $member = $this->member();
        CpdEntry::query()->forceCreate(['user_id' => $member->user_id, 'title' => 'Ethics course', 'activity_on' => now()->toDateString(), 'hours' => 3.5]);
        $opportunity = new Opportunity([
            'title' => 'Research grant', 'kind' => 'grant', 'organisation' => 'A funder', 'summary' => 'Funding.',
            'apply_url' => 'https://apply.example.test', 'closes_on' => now()->addMonth()->toDateString(),
        ]);
        $opportunity->forceFill(['slug' => 'research-grant', 'status' => 'published', 'published_at' => now()])->save();
        $quote = new ServiceRequest(['service' => 'rebranding', 'details' => 'A new logo and letterhead for my consultancy.']);
        $quote->forceFill(['user_id' => $member->user_id, 'status' => 'quoted', 'quote_amount' => 40000])->save();

        $this->actingAs($member->user)->get(route('membership.show'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('membership.activity.cpd_hours', 3.5)
                ->where('membership.activity.opportunities_open', 1)
                ->where('membership.activity.quotes_waiting', 1)
                ->where('membership.activity.services_open', 1)
                ->where('membership.activity.events_booked', 0)
                ->where('membership.activity.listed', false));
    }

    public function test_a_subscription_that_has_fallen_due_shows_with_the_last_day_of_grace(): void
    {
        Date::setTestNow('2027-01-20');
        $member = $this->member();
        $charge = Account::addCharge($member->user, ChargeKind::Subscription, 50000, null, 2027, $member);
        $charge->forceFill(['due_on' => '2027-01-10', 'created_at' => '2026-12-01'])->save();
        // Adding a charge re-reads the induction fee, which this test leaves out: put the active date back.
        $member->forceFill(['activated_at' => '2026-01-10'])->save();

        $this->actingAs($member->user)->get(route('membership.show'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('membership.standing', 'current')
                ->where('membership.due_now.amount', 50000)
                ->where('membership.due_now.year', 2027)
                ->where('membership.due_now.grace_ends', '9 February 2027')
                ->where('membership.due_now.grace_over', false));
    }

    public function test_a_subscription_due_later_is_not_due_now(): void
    {
        $member = $this->member();
        $charge = Account::addCharge($member->user, ChargeKind::Subscription, 50000, null, (int) now()->year + 1, $member);
        $charge->forceFill(['due_on' => now()->addMonths(2)->toDateString()])->save();

        $this->actingAs($member->user)->get(route('membership.show'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('membership.due_now', null)
                ->where('membership.next_due.amount', 50000));
    }

    public function test_a_lapsed_member_is_shown_as_lapsed_not_as_awaiting_their_induction_fee(): void
    {
        $member = $this->member(['lapsed_at' => now()]);

        $this->actingAs($member->user)->get(route('membership.show'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('membership.standing', 'lapsed')
                ->where('membership.active', false));
    }

    public function test_someone_awaiting_their_induction_fee_has_no_number_or_check_link_yet(): void
    {
        $member = $this->member(['number' => null, 'activated_at' => null]);

        $this->actingAs($member->user)->get(route('membership.show'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('membership.standing', 'awaiting')
                ->where('membership.verify_url', null)
                ->where('membership.documents', null));
    }
}
