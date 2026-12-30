<?php

namespace Tests\Feature\Events;

use App\Account\Account;
use App\Enums\Account\PaymentMethod;
use App\Enums\Events\EventStatus;
use App\Enums\Membership\Grade;
use App\Enums\UserRole;
use App\Models\Event;
use App\Models\Membership;
use App\Models\ResearchProfile;
use App\Models\State;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Chapter pages (phase 3, P3-4).
 */
class ChapterPagesTest extends TestCase
{
    use RefreshDatabase;

    private State $state;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00', 'Africa/Lagos'));
        $this->state = State::query()->where('slug', 'lagos')->firstOrFail();
    }

    private function member(string $first, string $last, bool $listed = true, ?State $state = null): Membership
    {
        $user = User::factory()->create(['first_name' => $first, 'last_name' => $last]);
        $membership = Membership::query()->create([
            'user_id' => $user->id,
            'number' => Membership::nextNumber(Grade::Member, 2026),
            'grade' => Grade::Member,
            'grade_since' => today()->toDateString(),
            'joined_on' => today()->toDateString(),
        ]);
        $membership->forceFill(['state_id' => ($state ?? $this->state)->id])->save();
        $induction = Account::addInductionFee($membership, null);
        Account::recordPayment($induction, $induction->amount, PaymentMethod::BankTransfer, CarbonImmutable::now(), null);
        ResearchProfile::query()->updateOrCreate(['user_id' => $user->id], ['listed' => $listed, 'show_details' => false, 'share_cv' => false]);

        return $membership->refresh();
    }

    private function staff(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => UserRole::Registrar])->save();

        return $user;
    }

    public function test_the_public_sees_chapters_coordinator_and_local_events_but_no_member_counts(): void
    {
        $coordinator = $this->member('Ngozi', 'Eze');
        $this->member('Bola', 'Ade', listed: false);
        $this->state->forceFill(['coordinator_id' => $coordinator->id])->save();

        $event = new Event([
            'title' => 'Lagos research meet-up', 'kind' => 'workshop', 'format' => 'in_person', 'access' => 'open',
            'summary' => 'Meet local researchers.', 'starts_at' => '2027-01-20 10:00', 'ends_at' => '2027-01-20 13:00',
            'venue' => 'Yaba', 'state_id' => $this->state->id, 'member_price' => 0, 'public_price' => 0, 'cpd_hours' => 0,
        ]);
        $event->forceFill(['slug' => 'lagos-research-meet-up-jan-2027', 'status' => EventStatus::Published, 'published_at' => now()])->save();

        $this->get(route('chapters.index'))->assertOk()
            ->assertSee('South West')->assertSee('Lagos')->assertSee('Coordinator: Ngozi Eze')
            // No member counts while the membership is small (2026-12-30).
            ->assertDontSee('2 members')->assertDontSee('No members yet')
            // The chapter's next event on the list, and on its tile.
            ->assertSee('Lagos research meet-up, in 50 days')
            ->assertSee('Lagos chapter, coordinator Ngozi Eze, event in 50 days')
            // Chapters with nothing going on share one line per region.
            ->assertSee('Other chapters:')
            ->assertDontSee('Your chapter');

        // Find your chapter: the chosen state opens its page; an unknown one stays on the list.
        $this->get(route('chapters.index', ['state' => 'kano']))->assertRedirect(route('chapters.show', 'kano'));
        $this->get(route('chapters.index', ['state' => 'nowhere']))->assertOk();

        // A signed-in member is pointed to their own chapter.
        $this->actingAs($coordinator->user)->get(route('chapters.index'))->assertSee('Your chapter')->assertSee('Open your chapter');
        auth()->logout();

        $this->get(route('chapters.show', 'lagos'))->assertOk()
            ->assertSee('Lagos chapter')->assertSee('Ngozi Eze')->assertSee('Lagos research meet-up')
            ->assertDontSee('Current members</dt>', false)
            ->assertSee('Current members can see who else is in this chapter')
            ->assertDontSee('Bola Ade')
            // Visitors are asked to join; the region's other chapters are linked.
            ->assertSee('Live in Lagos? Join OASIS')->assertSee(route('register'), false)
            ->assertSee('Other chapters in the South West region')->assertSee(route('chapters.show', 'oyo'), false);
        // An empty chapter reads like any other: no hint of how many members it has.
        $this->get(route('chapters.show', 'kebbi'))->assertSee('Live in Kebbi? Join OASIS')->assertDontSee('Be among the first')->assertSee('Not yet appointed');
        // Its own members are told it is theirs, and are not asked to join.
        $this->actingAs($coordinator->user)->get(route('chapters.show', 'lagos'))
            ->assertSee('This is your chapter')->assertDontSee('Join OASIS');
        $this->get(route('chapters.show', 'kano'))->assertDontSee('This is your chapter')->assertDontSee('Join OASIS');
        auth()->logout();
        $this->get(route('events.show', $event->slug))->assertSee('Lagos chapter');
        $this->get(route('chapters.show', 'atlantis'))->assertNotFound();
    }

    public function test_current_members_see_only_members_listed_in_the_directory(): void
    {
        $listed = $this->member('Ngozi', 'Eze');
        $this->member('Bola', 'Ade', listed: false);
        $this->member('Kemi', 'Okafor', state: State::query()->where('slug', 'oyo')->firstOrFail());

        $this->actingAs($listed->user)->get(route('chapters.show', 'lagos'))->assertOk()
            ->assertSee('Ngozi Eze')->assertDontSee('Bola Ade')->assertDontSee('Kemi Okafor')
            ->assertSee(route('members.index', ['chapter' => $this->state->id]), false);

        // A signed-in person who is not a current member sees no list.
        $this->actingAs(User::factory()->create())->get(route('chapters.show', 'lagos'))
            ->assertSee('Current members can see who else is in this chapter')->assertDontSee('Ngozi Eze');
    }

    public function test_a_coordinator_shows_only_while_current(): void
    {
        $coordinator = $this->member('Ngozi', 'Eze');
        $this->state->forceFill(['coordinator_id' => $coordinator->id])->save();
        $coordinator->forceFill(['lapsed_at' => now()])->save();

        $this->get(route('chapters.show', 'lagos'))->assertSee('Not yet appointed')->assertDontSee('Ngozi Eze');
    }

    public function test_staff_choose_a_current_member_as_coordinator(): void
    {
        $staff = $this->staff();
        $member = $this->member('Ngozi', 'Eze');
        $notCurrent = Membership::query()->create([
            'user_id' => User::factory()->create()->id, 'number' => 'X-1', 'grade' => Grade::Member,
            'grade_since' => today()->toDateString(), 'joined_on' => today()->toDateString(),
        ]);

        $this->actingAs($staff)->get(route('admin.chapters.index'))->assertInertia(fn (Assert $page) => $page
            ->component('admin/chapters/index')
            ->has('candidates', 1)
            ->where('candidates.0.name', 'Ngozi Eze'));

        $this->actingAs($staff)->post(route('admin.chapters.coordinator', $this->state), ['membership_id' => $notCurrent->id])
            ->assertSessionHasErrors('membership_id');
        $this->actingAs($staff)->post(route('admin.chapters.coordinator', $this->state), ['membership_id' => $member->id])
            ->assertSessionHasNoErrors();
        $this->assertSame($member->id, $this->state->refresh()->coordinator_id);

        $this->actingAs($staff)->post(route('admin.chapters.coordinator', $this->state), ['membership_id' => null]);
        $this->assertNull($this->state->refresh()->coordinator_id);

        $this->actingAs($member->user)->post(route('admin.chapters.coordinator', $this->state), ['membership_id' => $member->id])->assertForbidden();
    }
}
