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
        $this->get(route('opportunities.index'))->assertOk()->assertSee('Doctoral research fellowship')->assertSee('Closes 31 January 2027');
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

    public function test_members_only_details_are_hidden_from_everyone_else(): void
    {
        $item = $this->published(['members_only' => true]);

        $this->get(route('opportunities.index'))->assertSee('Doctoral research fellowship')->assertSee('Members only')
            ->assertDontSee('Three years of funding');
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
        $this->get(route('opportunities.show', $item->slug))->assertOk()->assertSee('This opportunity closed on 31 January 2027')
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
            ->assertInertia(fn (Assert $page) => $page->where('counts.suggested', 1)->where('items.data.0.suggested_by', $member->name));

        $this->actingAs($editor)->post(route('admin.opportunities.publish', $item))->assertSessionHasNoErrors();
        Notification::assertSentTo($member, SuggestionPublished::class);
        $this->actingAs($member)->get(route('membership.opportunities.suggest'))
            ->assertInertia(fn (Assert $page) => $page->where('suggestions.0.status_label', 'On the board'));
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

    public function test_only_current_members_suggest_and_they_cannot_set_members_only(): void
    {
        $this->actingAs(User::factory()->create())->get(route('membership.opportunities.suggest'))->assertRedirect(route('membership.show'));
        $this->actingAs(User::factory()->create())->post(route('membership.opportunities.suggest.store'), $this->form())
            ->assertSessionHasErrors('title');

        $member = $this->member();
        $this->actingAs($member)->post(route('membership.opportunities.suggest.store'), [...$this->form(), 'members_only' => true])
            ->assertSessionHasErrors('members_only');
        $this->assertSame(0, Opportunity::query()->count());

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
