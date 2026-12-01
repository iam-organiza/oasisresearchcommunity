<?php

namespace Tests\Feature\Opportunities;

use App\Account\Account;
use App\Enums\Account\PaymentMethod;
use App\Enums\Membership\Grade;
use App\Enums\Opportunities\OpportunityStatus;
use App\Enums\UserRole;
use App\Models\Membership;
use App\Models\Opportunity;
use App\Models\User;
use App\Notifications\Account\MonthlyUpdate;
use App\Notifications\Opportunities\OpportunitySuggested;
use App\Notifications\Opportunities\SuggestionDeclined;
use App\Notifications\Opportunities\SuggestionPublished;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The opportunities board (phase 4, P4-1).
 */
class OpportunityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00', 'Africa/Lagos'));
    }

    private function editor(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => UserRole::Editor])->save();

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
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function form(array $changes = []): array
    {
        return [
            'title' => 'Doctoral research fellowship in public health',
            'kind' => 'scholarship',
            'organisation' => 'University of Ibadan',
            'location' => 'Ibadan',
            'summary' => 'Three years of funding for a PhD on maternal health.',
            'description' => "Covers fees and a stipend.\n\nOpen to Nigerian graduates.",
            'apply_url' => 'https://apply.example.test/fellowship',
            'apply_note' => '',
            'closes_on' => '2027-01-31',
            ...$changes,
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function published(array $attributes = []): Opportunity
    {
        $item = new Opportunity([...$this->form(), ...$attributes]);
        $item->forceFill(['slug' => Opportunity::uniqueSlug($item->title), 'status' => OpportunityStatus::Published, 'published_at' => now()])->save();

        return $item;
    }

    public function test_editors_create_a_draft_and_publish_it(): void
    {
        $editor = $this->editor();

        $this->actingAs($editor)->post(route('admin.opportunities.store'), [...$this->form(), 'members_only' => false])->assertSessionHasNoErrors();
        $item = Opportunity::query()->sole();
        $this->assertSame(OpportunityStatus::Draft, $item->status);
        $this->get(route('opportunities.show', $item->slug))->assertNotFound();

        $this->actingAs($editor)->post(route('admin.opportunities.publish', $item))->assertSessionHasNoErrors();
        $this->get(route('opportunities.index'))->assertOk()->assertSee('Doctoral research fellowship')->assertSee('31 Jan')->assertSee('New');
        $this->get(route('opportunities.show', $item->slug))->assertOk()
            ->assertSee('Open to Nigerian graduates.')->assertSee('https://apply.example.test/fellowship', false);

        // Taking it down makes it a draft again.
        $this->actingAs($editor)->post(route('admin.opportunities.unpublish', $item));
        $this->assertSame(OpportunityStatus::Draft, $item->refresh()->status);
    }

    public function test_the_form_needs_a_way_to_apply_and_a_future_closing_date(): void
    {
        $this->actingAs($this->editor())->post(route('admin.opportunities.store'), $this->form([
            'apply_url' => '', 'apply_note' => '', 'closes_on' => '2026-11-30',
        ]))->assertSessionHasErrors(['apply_url', 'apply_note', 'closes_on']);

        $this->actingAs($this->editor())->post(route('admin.opportunities.store'), $this->form([
            'apply_url' => 'http://plain.example.test',
        ]))->assertSessionHasErrors('apply_url');
    }

    public function test_the_page_leads_with_the_deadline_and_offers_it_as_a_calendar_reminder(): void
    {
        $open = $this->published(['title' => 'Doctoral research fellowship', 'closes_on' => '2026-12-03']);
        $this->get(route('opportunities.show', $open->slug))->assertOk()
            ->assertSee('Thu 3 Dec 2026')->assertSee('Closes in 2 days')
            ->assertSee('Apply on their website')->assertSee('Add the deadline to your calendar');

        $ics = (string) $this->get(route('opportunities.calendar', $open->slug))->assertOk()
            ->assertHeader('Content-Type', 'text/calendar; charset=utf-8')->getContent();
        $this->assertStringContainsString("DTSTART;VALUE=DATE:20261203\r\n", $ics);
        $this->assertStringContainsString('SUMMARY:Closes: Doctoral research fellowship', $ics);

        // Members-only: visitors get the gate and no reminder; members get both.
        $locked = $this->published(['title' => 'Members grant', 'members_only' => true]);
        $this->get(route('opportunities.show', $locked->slug))->assertSee('Sign in to see it')->assertSee('Join OASIS')->assertDontSee('Add the deadline');
        $this->get(route('opportunities.calendar', $locked->slug))->assertRedirect(route('opportunities.show', $locked->slug));
        $this->actingAs($this->member())->get(route('opportunities.calendar', $locked->slug))->assertOk();
        auth()->logout();

        // Closed: says so, points to what is open, and no reminder.
        $this->travelTo(CarbonImmutable::parse('2026-12-05 09:00', 'Africa/Lagos'));
        $this->get(route('opportunities.show', $open->slug))->assertSee('Applications have closed.')->assertSee('See scholarships open now')->assertDontSee('Apply on their website');
        $this->get(route('opportunities.calendar', $open->slug))->assertNotFound();
    }

    public function test_the_staff_list_shows_days_left_links_and_searches(): void
    {
        $item = $this->published(['title' => 'Doctoral research fellowship', 'organisation' => 'Ahmadu Bello University', 'closes_on' => '2026-12-08']);
        $this->published(['title' => 'Field data officer', 'organisation' => 'NCDC']);

        $this->actingAs($this->editor())->get(route('admin.opportunities.index', ['search' => 'ahmadu']))->assertInertia(fn (Assert $page) => $page
            ->has('items.data', 1)
            ->where('search', 'ahmadu')
            ->where('items.data.0.days', 7)
            ->where('items.data.0.status', 'published')
            ->where('items.data.0.public_url', route('opportunities.show', $item->slug)));
        $this->get(route('admin.opportunities.index', ['search' => 'nothing like it']))->assertInertia(fn (Assert $page) => $page->has('items.data', 0));
    }

    public function test_the_board_filters_by_kind_with_counts(): void
    {
        $this->published(['title' => 'Doctoral research fellowship', 'kind' => 'scholarship']);
        $this->published(['title' => 'Field data officer', 'kind' => 'job']);
        $this->published(['title' => 'Survey analyst', 'kind' => 'job']);

        $this->get(route('opportunities.index'))->assertOk()
            ->assertViewHas('total', 3)
            ->assertViewHas('kinds', fn ($kinds) => $kinds->map(fn ($row) => $row['kind']->value.':'.$row['count'])->all() === ['scholarship:1', 'job:2'])
            ->assertSee('Scholarships')->assertSee('Jobs');
        $this->get(route('opportunities.index', ['kind' => 'job']))->assertOk()
            ->assertSee('Field data officer')->assertSee('Survey analyst')->assertDontSee('Doctoral research fellowship');
        $this->get(route('opportunities.index', ['kind' => 'grant']))->assertOk()->assertSee('No grants are open right now.');
        $this->get(route('opportunities.index', ['kind' => 'nonsense']))->assertOk()->assertSee('Doctoral research fellowship');
    }

    public function test_members_only_details_are_hidden_from_everyone_else(): void
    {
        $item = $this->published(['members_only' => true]);

        $this->get(route('opportunities.index'))->assertSee('Doctoral research fellowship')->assertSee('Members only')
            ->assertDontSee('Three years of funding')
            ->assertSee('The details and how to apply are for current members.')
            ->assertSee(route('opportunities.sign-in', $item->slug), false);
        $this->get(route('opportunities.show', $item->slug))->assertOk()->assertSee('For OASIS members')
            ->assertDontSee('Open to Nigerian graduates.')->assertDontSee('apply.example.test');
        $this->get(route('opportunities.sign-in', $item->slug))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get(route('opportunities.show', $item->slug))->assertDontSee('apply.example.test');

        $this->actingAs($this->member())->get(route('opportunities.show', $item->slug))->assertSee('Open to Nigerian graduates.')
            ->assertSee('apply.example.test');
    }

    public function test_after_the_closing_date_it_leaves_the_list_but_keeps_its_page(): void
    {
        $item = $this->published();
        $this->travelTo(CarbonImmutable::parse('2027-02-01 09:00', 'Africa/Lagos'));

        $this->get(route('opportunities.index'))->assertDontSee('Doctoral research fellowship')->assertSee('Nothing is open right now.');
        $this->get(route('opportunities.show', $item->slug))->assertOk()->assertSee('Closed on')->assertSee('Sun 31 Jan 2027')->assertSee('Applications have closed.')
            ->assertDontSee('Apply on their website');
        $this->actingAs($this->editor())->get(route('admin.opportunities.index', ['show' => 'closed']))
            ->assertInertia(fn (Assert $page) => $page->where('counts.closed', 1)->where('counts.open', 0));
    }

    public function test_a_member_suggests_and_the_editors_publish_it(): void
    {
        $editor = $this->editor();
        $member = $this->member();

        $this->actingAs($member)->post(route('membership.opportunities.suggest.store'), $this->form())->assertSessionHasNoErrors();
        $item = Opportunity::query()->sole();
        $this->assertSame(OpportunityStatus::Suggested, $item->status);
        $this->assertFalse($item->members_only);
        Notification::assertSentTo($editor, OpportunitySuggested::class);
        $this->get(route('opportunities.show', $item->slug))->assertNotFound();

        $this->actingAs($editor)->get(route('admin.opportunities.index', ['show' => 'suggested']))
            ->assertInertia(fn (Assert $page) => $page->where('counts.suggested', 1)->where('items.data.0.suggested_by', $member->name)
                ->where('items.data.0.sent_days', 0)
                ->where('items.data.0.public_url', null));

        $this->actingAs($editor)->post(route('admin.opportunities.publish', $item))->assertSessionHasNoErrors();
        Notification::assertSentTo($member, SuggestionPublished::class);
        $this->actingAs($member)->get(route('membership.opportunities.suggest'))
            ->assertInertia(fn (Assert $page) => $page->where('suggestions.0.status_label', 'On the board'));
    }

    public function test_a_suggestion_carries_a_note_and_the_same_link_is_not_taken_twice(): void
    {
        $editor = $this->editor();
        $member = $this->member();
        $this->published(['apply_url' => 'https://apply.example.test/fellowship']);

        // The same call, written differently, is already on the board.
        $this->actingAs($member)->post(route('membership.opportunities.suggest.store'), $this->form(['apply_url' => 'https://www.Apply.example.test/fellowship/']))
            ->assertSessionHasErrors(['apply_url' => 'This is already on the board as "Doctoral research fellowship in public health".']);

        // A new one, with a note for the editors.
        $this->post(route('membership.opportunities.suggest.store'), $this->form([
            'title' => 'Malaria field fellowship', 'apply_url' => 'https://apply.example.test/malaria',
            'suggestion_note' => 'Shared on the NIMR mailing list this week.',
        ]))->assertSessionHasNoErrors();
        $item = Opportunity::query()->where('title', 'Malaria field fellowship')->sole();
        $this->assertSame('Shared on the NIMR mailing list this week.', $item->suggestion_note);
        Notification::assertSentTo($editor, OpportunitySuggested::class, fn (OpportunitySuggested $mail) => str_contains(json_encode($mail->toMail($editor)->viewData) ?: '', 'NIMR mailing list'));

        // Sent again by someone else: the editors already have it.
        $this->actingAs($this->member())->post(route('membership.opportunities.suggest.store'), $this->form(['apply_url' => 'https://apply.example.test/malaria']))
            ->assertSessionHasErrors(['apply_url' => 'The editors already have this one, as "Malaria field fellowship".']);

        $this->actingAs($member)->get(route('membership.opportunities.suggest'))->assertInertia(fn (Assert $page) => $page
            ->where('suggestions.0.days', 0)
            ->where('open.0.key', 'apply.example.test/fellowship'));
        $this->actingAs($editor)->get(route('admin.opportunities.edit', $item))->assertInertia(fn (Assert $page) => $page
            ->where('opportunity.suggestion_note', 'Shared on the NIMR mailing list this week.'));
    }

    public function test_editors_decline_a_suggestion_with_a_reason(): void
    {
        $member = $this->member();
        $this->actingAs($member)->post(route('membership.opportunities.suggest.store'), $this->form());
        $item = Opportunity::query()->sole();

        $this->actingAs($this->editor())->post(route('admin.opportunities.decline', $item), ['decline_reason' => ''])
            ->assertSessionHasErrors('decline_reason');
        $this->actingAs($this->editor())->post(route('admin.opportunities.decline', $item), ['decline_reason' => 'The call closed last week.'])
            ->assertSessionHasNoErrors();

        $this->assertSame(OpportunityStatus::Declined, $item->refresh()->status);
        Notification::assertSentTo($member, SuggestionDeclined::class);
    }

    public function test_anyone_signed_in_suggests_but_members_only_stays_for_members(): void
    {
        // Open to anyone signed in since 2026-12-01; the editors check every suggestion.
        $this->published(['title' => 'Members grant', 'members_only' => true, 'apply_url' => 'https://apply.example.test/members-grant']);
        $this->published(['title' => 'Open grant', 'apply_url' => 'https://apply.example.test/open-grant']);
        $outsider = User::factory()->create();

        // A members-only listing's link is not shown to them, even for the duplicate check.
        $this->actingAs($outsider)->get(route('membership.opportunities.suggest'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('membership/suggest-opportunity')
            ->has('open', 1)
            ->where('open.0.title', 'Open grant'));
        $this->actingAs($outsider)->post(route('membership.opportunities.suggest.store'), $this->form())->assertSessionHasNoErrors();
        $this->assertSame(OpportunityStatus::Suggested, Opportunity::query()->where('suggested_by', $outsider->id)->sole()->status);

        $member = $this->member();
        $this->actingAs($member)->get(route('membership.opportunities.suggest'))->assertInertia(fn (Assert $page) => $page->has('open', 2));
        $this->actingAs($member)->post(route('membership.opportunities.suggest.store'), [...$this->form(['apply_url' => 'https://apply.example.test/other']), 'members_only' => true])
            ->assertSessionHasErrors('members_only');
        $this->assertSame(3, Opportunity::query()->count());

        // Members' staff pages stay closed to them.
        $this->actingAs($member)->get(route('admin.opportunities.index'))->assertForbidden();
    }

    public function test_new_opportunities_go_in_the_monthly_email(): void
    {
        $member = $this->member();
        $this->published();
        $this->published(['title' => 'Old grant', 'closes_on' => '2027-03-01'])->forceFill(['published_at' => now()->subMonths(2)])->save();

        $this->artisan('membership:newsletter')->assertSuccessful();

        Notification::assertSentTo($member, MonthlyUpdate::class, function (MonthlyUpdate $mail) use ($member) {
            $html = (string) $mail->toMail($member)->render();

            return $mail->opportunities?->count() === 1
                && str_contains($html, 'New opportunities')
                && str_contains($html, 'Doctoral research fellowship')
                && ! str_contains($html, 'Old grant');
        });
    }
}
