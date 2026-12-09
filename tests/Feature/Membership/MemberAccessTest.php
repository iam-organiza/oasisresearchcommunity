<?php

namespace Tests\Feature\Membership;

use App\Enums\Membership\Grade;
use App\Models\Membership;
use App\Models\MembershipApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Member features are never hidden from people who cannot use them yet:
 * every page opens as a locked preview that says what they need first,
 * and the actions behind them still refuse (user's rule, 2026-12-01).
 */
class MemberAccessTest extends TestCase
{
    use RefreshDatabase;

    private function membership(User $user, array $fields = []): Membership
    {
        return Membership::query()->create($fields + [
            'user_id' => $user->id, 'grade' => Grade::Member, 'joined_on' => '2026-11-01',
        ]);
    }

    public function test_someone_new_is_told_to_apply(): void
    {
        $this->actingAs(User::factory()->create())->get(route('membership.show'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.access.current', false)
                ->where('auth.access.has_record', false)
                ->where('auth.access.need', fn ($need) => str_contains($need, 'Apply to join'))
                ->where('auth.access.action.label', 'Apply for membership')
                ->where('auth.access.action.url', route('membership.show')));
    }

    public function test_a_member_waiting_for_their_induction_fee_is_told_to_pay_it(): void
    {
        $user = User::factory()->create();
        $this->membership($user);

        $this->actingAs($user)->get(route('membership.services.index'))->assertInertia(fn (Assert $page) => $page
            ->component('membership/locked')
            ->where('auth.access.has_record', true)
            ->where('auth.access.action.label', 'Pay the induction fee')
            ->where('auth.access.action.url', route('membership.account')));
        // On the register, so their own CPD record and profile are open already.
        $this->actingAs($user)->get(route('membership.cpd'))->assertInertia(fn (Assert $page) => $page->component('membership/cpd'));
    }

    public function test_a_lapsed_member_is_told_to_pay_their_dues(): void
    {
        $user = User::factory()->create();
        $this->membership($user, ['number' => 'OASIS/MEM/2026/0001', 'activated_at' => now()->subYear(), 'lapsed_at' => now()]);

        $this->assertLocked($this->actingAs($user)->get(route('membership.services.index')), 'services', 'lapsed');
        $this->actingAs($user)->get(route('membership.show'))->assertInertia(fn (Assert $page) => $page
            ->where('auth.access.action.label', 'Pay your dues')
            ->where('auth.access.has_number', true));
        // Their way back is the dues, not the steps to join.
        $this->actingAs($user)->get(route('membership.services.index'))->assertInertia(fn (Assert $page) => $page
            ->where('journey', []));
    }

    public function test_the_locked_page_shows_how_far_along_the_way_in_someone_is(): void
    {
        $this->actingAs(User::factory()->create())->get(route('members.index'))->assertInertia(fn (Assert $page) => $page
            ->component('membership/locked')
            ->has('journey', 6)
            ->where('journey.0.key', 'apply')
            ->where('journey.0.state', 'current')
            ->where('journey.5.key', 'member')
            ->where('journey.5.state', 'upcoming'));

        $applicant = User::factory()->create();
        MembershipApplication::query()->forceCreate([
            'user_id' => $applicant->id, 'status' => 'offered', 'route' => 'exam',
            'offered_grade' => Grade::Member, 'submitted_at' => now()->subDays(3),
        ]);

        $this->actingAs($applicant)->get(route('members.index'))->assertInertia(fn (Assert $page) => $page
            ->where('journey.0.state', 'done')
            ->where('journey.1.key', 'offer')
            ->where('journey.1.state', 'current')
            ->where('auth.access.action.label', 'See your offer'));
    }

    public function test_a_current_member_has_nothing_locked(): void
    {
        $user = User::factory()->create();
        $this->membership($user, ['number' => 'OASIS/MEM/2026/0001', 'activated_at' => now()]);

        $this->actingAs($user)->get(route('membership.services.index'))->assertInertia(fn (Assert $page) => $page
            ->component('membership/services')
            ->where('auth.access.current', true)
            ->where('auth.access.need', null)
            ->where('auth.access.action', null));
    }

    public function test_the_locked_pages_show_what_the_feature_holds_but_no_one_s_details(): void
    {
        $outsider = User::factory()->create();

        $this->actingAs($outsider)->get(route('membership.services.index'))->assertInertia(fn (Assert $page) => $page
            ->has('facts.services', 4)
            ->missing('requests'));
        $this->actingAs($outsider)->get(route('membership.upgrade'))->assertInertia(fn (Assert $page) => $page
            ->has('facts.grades', 4)
            ->where('facts.grades.0.label', 'Student Member'));
        $this->actingAs($outsider)->get(route('members.index'))->assertInertia(fn (Assert $page) => $page
            ->where('facts.listed', 0)
            ->missing('members'));

        // The actions behind them still refuse.
        $this->actingAs($outsider)->post(route('membership.services.store'), [
            'service' => 'digitisation', 'details' => str_repeat('Forty reports to scan. ', 3),
        ])->assertSessionHasErrors('details');
        $this->actingAs($outsider)->post(route('membership.posts.store'), ['title' => 'A post', 'content' => '<p>Text</p>'])
            ->assertForbidden();
    }
}
