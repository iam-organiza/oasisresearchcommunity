<?php

namespace Tests\Feature\Opportunities;

use App\Enums\Opportunities\OpportunityStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Site\OpportunityController;
use App\Models\Opportunity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OpportunityPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_board_shows_a_page_at_a_time_soonest_deadline_first(): void
    {
        foreach (range(1, 30) as $day) {
            $this->open(sprintf('Scholarship %02d', $day), $day, 'scholarship');
        }
        $this->open('Research grant', 40, 'grant');

        $first = $this->get(route('opportunities.index'))->assertOk();
        $this->assertSame(OpportunityController::PER_PAGE, substr_count($first->getContent(), 'after:absolute after:inset-0'));
        $first->assertSeeInOrder(['Scholarship 01', 'Scholarship 02'])
            ->assertDontSee('Scholarship 25')
            ->assertSee('1 to 24 of 31, soonest deadline first')
            ->assertSee('rel="next"', false)
            ->assertSee('<link rel="canonical" href="'.route('opportunities.index').'">', false);

        $second = $this->get(route('opportunities.index', ['page' => 2]))->assertOk();
        $this->assertSame(7, substr_count($second->getContent(), 'after:absolute after:inset-0'));
        $second->assertSee('Scholarship 25')
            ->assertSee('Research grant')
            ->assertDontSee('Scholarship 24')
            ->assertSee('<title>Opportunities, page 2', false)
            ->assertSee('<link rel="canonical" href="'.route('opportunities.index', ['page' => 2]).'">', false);
    }

    public function test_the_kind_tabs_count_everything_open_and_the_pages_keep_the_kind(): void
    {
        foreach (range(1, 26) as $day) {
            $this->open(sprintf('Scholarship %02d', $day), $day, 'scholarship');
        }
        $this->open('Research grant', 3, 'grant');

        $page = $this->get(route('opportunities.index', ['kind' => 'scholarship']))->assertOk();
        $page->assertDontSee('Research grant')
            ->assertSee('1 to 24 of 26, soonest deadline first')
            ->assertSee(e(route('opportunities.index', ['kind' => 'scholarship', 'page' => 2])), false)
            ->assertSeeInOrder(['All', '27', 'Scholarships', '26', 'Grants', '1']);
    }

    public function test_a_page_past_the_end_goes_to_the_last_page(): void
    {
        foreach (range(1, 26) as $day) {
            $this->open(sprintf('Scholarship %02d', $day), $day, 'scholarship');
        }

        $this->get(route('opportunities.index', ['page' => 5]))->assertRedirect(route('opportunities.index', ['page' => 2]));
        $this->get(route('opportunities.index', ['kind' => 'grant', 'page' => 3]))->assertRedirect(route('opportunities.index', ['kind' => 'grant']));
        $this->get(route('opportunities.index', ['kind' => 'grant']))->assertOk()->assertSee('No grants are open right now.');
    }

    public function test_anyone_signed_in_sees_the_suggest_button_including_admins_without_a_membership(): void
    {
        $this->get(route('opportunities.index'))->assertOk()->assertDontSee('Suggest an opportunity');

        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->actingAs($admin)->get(route('opportunities.index'))->assertOk()->assertSee('Suggest an opportunity');
        $this->actingAs($admin)->get(route('membership.opportunities.suggest'))->assertOk();

        $this->actingAs(User::factory()->create())->get(route('opportunities.index'))->assertSee('Suggest an opportunity');
    }

    private function open(string $title, int $daysLeft, string $kind): Opportunity
    {
        $item = new Opportunity([
            'title' => $title, 'kind' => $kind, 'organisation' => 'University of Ibadan', 'location' => 'Ibadan',
            'summary' => 'Funding for research.', 'description' => 'Covers fees.',
            'apply_url' => 'https://apply.example.test/'.$daysLeft, 'apply_note' => '',
            'closes_on' => CarbonImmutable::today()->addDays($daysLeft)->toDateString(),
        ]);
        $item->forceFill(['slug' => Opportunity::uniqueSlug($title), 'status' => OpportunityStatus::Published, 'published_at' => now()->subMonth()])->save();

        return $item;
    }
}
