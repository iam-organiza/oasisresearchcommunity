<?php

namespace Tests\Feature\Membership;

use App\Enums\Membership\Grade;
use App\Membership\ResearchProfiles;
use App\Models\Membership;
use App\Models\State;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The member directory (phase 2, P2-3).
 */
class DirectoryTest extends TestCase
{
    use RefreshDatabase;

    private int $numbers = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    /**
     * @param  array<string, mixed>  $profile
     * @param  array<string, mixed>  $membership
     */
    private function member(string $first, string $last, array $profile = [], array $membership = []): Membership
    {
        $member = Membership::query()->create($membership + [
            'user_id' => User::factory()->create(['first_name' => $first, 'last_name' => $last])->id,
            'grade' => Grade::Member, 'joined_on' => '2026-11-01',
            'number' => sprintf('OASIS/MEM/2026/%04d', ++$this->numbers), 'activated_at' => now(),
            'state_id' => State::query()->where('slug', 'nasarawa')->value('id'),
        ]);
        ResearchProfiles::for($member->user)->forceFill($profile + ['listed' => true])->save();

        return $member;
    }

    private function viewer(): User
    {
        return $this->member('Viewer', 'Zz', ['listed' => false])->user;
    }

    public function test_only_current_members_who_chose_it_are_listed_with_name_grade_and_chapter(): void
    {
        $this->member('Ada', 'Obi', ['institution' => 'Federal University Lafia', 'areas' => ['Soil science']]);
        $this->member('Bala', 'Musa', ['listed' => false]);
        $this->member('Chi', 'Eze', [], ['lapsed_at' => now()]);
        $this->member('Dayo', 'Ade', [], ['activated_at' => null, 'number' => null]);

        $this->actingAs($this->viewer())->get(route('members.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('directory/index')
                ->where('members.total', 1)
                ->where('members.data.0.name', 'Ada Obi')
                ->where('members.data.0.grade', 'Member')
                ->where('members.data.0.chapter', 'Nasarawa')
                // Details are hidden unless they chose to show them.
                ->where('members.data.0.institution', null)
                ->where('members.data.0.areas', [])
                ->where('me.listed', false)
                ->missing('members.data.0.email')
                ->missing('members.data.0.number'));
    }

    public function test_the_page_is_for_signed_in_current_members_only(): void
    {
        $this->get(route('members.index'))->assertRedirect(route('login'));

        $applicant = User::factory()->create();
        $this->actingAs($applicant)->get(route('members.index'))->assertRedirect(route('membership.show'));

        $lapsed = $this->member('Lapsed', 'Member', [], ['lapsed_at' => now()]);
        $this->actingAs($lapsed->user)->get(route('members.index'))->assertRedirect(route('membership.show'));
        $this->actingAs($lapsed->user)->get(route('membership.show'))
            ->assertInertia(fn (Assert $page) => $page->where('auth.isCurrentMember', false)->where('auth.isMember', true));

        $this->actingAs($this->viewer())->get(route('membership.show'))
            ->assertInertia(fn (Assert $page) => $page->where('auth.isCurrentMember', true));
    }

    public function test_search_finds_names_and_only_the_details_members_show(): void
    {
        $this->member('Ada', 'Obi', ['show_details' => true, 'institution' => 'Federal University Lafia', 'areas' => ['Soil science', 'Agronomy', 'Yorùbá farming terms']]);
        $this->member('Bala', 'Musa', ['show_details' => false, 'institution' => 'Federal University Lafia', 'areas' => ['Soil science']]);
        $this->actingAs($this->viewer());

        $names = fn (string $query) => collect($this->get(route('members.index', ['search' => $query]))->viewData('page')['props']['members']['data'])->pluck('name')->all();

        $this->assertSame(['Ada Obi'], $names('obi ada'));
        $this->assertSame(['Bala Musa'], $names('Musa'));
        $this->assertSame(['Ada Obi'], $names('soil'));
        $this->assertSame(['Ada Obi'], $names('AGRONOMY'));
        $this->assertSame(['Ada Obi'], $names('yorùbá'));
        $this->assertSame(['Ada Obi'], $names('Lafia'));
        $this->assertSame([], $names('100%'));
    }

    public function test_grade_and_chapter_filters(): void
    {
        $this->member('Ada', 'Obi', [], ['grade' => Grade::Fellow]);
        $this->member('Bala', 'Musa', [], ['state_id' => State::query()->where('slug', 'lagos')->value('id')]);
        $this->actingAs($this->viewer());

        $this->get(route('members.index', ['grade' => 'fellow']))->assertInertia(fn (Assert $page) => $page->where('members.total', 1)->where('members.data.0.name', 'Ada Obi'));
        $lagos = (string) State::query()->where('slug', 'lagos')->value('id');
        $this->get(route('members.index', ['chapter' => $lagos]))->assertInertia(fn (Assert $page) => $page
            ->where('members.total', 1)
            ->where('members.data.0.name', 'Bala Musa')
            ->where('chapters', fn ($chapters) => collect($chapters)->pluck('label')->sort()->values()->all() === ['Lagos', 'Nasarawa']));
    }

    public function test_members_can_be_found_by_a_whole_research_area(): void
    {
        $this->member('Ada', 'Obi', ['show_details' => true, 'areas' => ['Soil science', 'Agronomy']]);
        $this->member('Bala', 'Musa', ['show_details' => true, 'areas' => ['soil science', 'Soil science teaching']]);
        $this->member('Chi', 'Eze', ['show_details' => true, 'areas' => ['Soil science', 'Yorùbá farming terms']]);
        // Hidden areas neither match nor count.
        $this->member('Dayo', 'Ade', ['show_details' => false, 'areas' => ['Agronomy']]);
        $viewer = $this->viewer();
        $this->actingAs($viewer);

        $names = fn (string $area) => collect($this->get(route('members.index', ['area' => $area]))->viewData('page')['props']['members']['data'])->pluck('name')->all();

        // Whole areas only, in any case: "Soil science teaching" is not "Soil science".
        $this->assertSame(['Chi Eze', 'Bala Musa', 'Ada Obi'], $names('SOIL SCIENCE'));
        $this->assertSame(['Ada Obi'], $names('Agronomy'));
        $this->assertSame(['Chi Eze'], $names('Yorùbá farming terms'));
        $this->assertSame([], $names('soil'));
        // Quotes and wildcards are dropped, so this is no filter at all.
        $this->assertSame(['Dayo Ade', 'Chi Eze', 'Bala Musa', 'Ada Obi'], $names('%"'));

        $this->get(route('members.index', ['area' => 'Agronomy']))->assertInertia(fn (Assert $page) => $page
            ->where('filters.area', 'Agronomy')
            ->where('me.ref', $viewer->user_ref)
            ->where('members.data.0.grade_key', 'member')
            // Counted once per member, most common spelling first.
            ->where('areas.0', ['label' => 'Soil science', 'count' => 3])
            ->where('areas', fn ($areas) => collect($areas)->firstWhere('label', 'Agronomy')['count'] === 1));
    }

    public function test_an_entry_shows_details_and_cv_only_as_the_member_chose(): void
    {
        $ada = $this->member('Ada', 'Obi', [
            'show_details' => true, 'bio' => 'Soil and food security.', 'orcid' => '0000-0002-1825-0097',
            'links' => ['linkedin' => 'https://www.linkedin.com/in/ada-obi'], 'areas' => ['Soil science'],
        ]);
        $ada->user->publications()->create(['title' => 'Cassava yields', 'venue' => 'OASIS Journal of Agriculture', 'year' => 2025, 'position' => 0]);
        $viewer = $this->viewer();
        $this->actingAs($viewer);

        $this->get(route('members.show', $ada->user->user_ref))->assertInertia(fn (Assert $page) => $page
            ->component('directory/show')
            ->where('member.bio', 'Soil and food security.')
            ->where('member.orcid', '0000-0002-1825-0097')
            ->where('member.links.0.label', 'LinkedIn')
            ->where('member.publications.0.title', 'Cassava yields')
            ->where('member.cv', null)
            ->where('member.member_since', 2026)
            ->where('member.chapter_url', route('members.index', ['chapter' => $ada->state_id]))
            ->where('member.is_me', false)
            // What is hidden is only said to the member themselves.
            ->where('member.hidden', null));

        // A CV, shared: downloadable by other current members.
        $this->actingAs($ada->user)->post(route('membership.profile.cv.store'), ['cv' => UploadedFile::fake()->createWithContent('Ada CV.pdf', '%PDF-1.7 ada')]);
        $ada->user->researchProfile()->update(['share_cv' => true]);
        $this->actingAs($viewer)->get(route('members.show', $ada->user->user_ref))
            ->assertInertia(fn (Assert $page) => $page
                ->where('member.cv.url', route('members.cv', $ada->user->user_ref))
                ->where('member.cv.type', 'PDF')
                ->where('member.cv.size', strlen('%PDF-1.7 ada')));
        $this->get(route('members.cv', $ada->user->user_ref))->assertOk()->assertDownload('Ada CV.pdf');

        // Details off: the CV and everything else go with them.
        $ada->user->researchProfile()->update(['show_details' => false]);
        $this->get(route('members.show', $ada->user->user_ref))->assertInertia(fn (Assert $page) => $page
            ->where('member.bio', null)
            ->where('member.publications', [])
            ->where('member.cv', null));
        $this->get(route('members.cv', $ada->user->user_ref))->assertNotFound();
    }

    public function test_unlisted_and_lapsed_members_have_no_entry(): void
    {
        $hidden = $this->member('Bala', 'Musa', ['listed' => false]);
        $lapsed = $this->member('Chi', 'Eze', [], ['lapsed_at' => now()]);
        $this->actingAs($this->viewer());

        $this->get(route('members.show', $hidden->user->user_ref))->assertNotFound();
        $this->get(route('members.show', $lapsed->user->user_ref))->assertNotFound();
        $this->get(route('members.cv', $hidden->user->user_ref))->assertNotFound();
    }

    public function test_a_member_sees_their_own_entry_as_others_do(): void
    {
        $ada = $this->member('Ada', 'Obi');

        $this->actingAs($ada->user)->get(route('members.index'))->assertInertia(fn (Assert $page) => $page
            ->where('me.listed', true)
            ->where('me.url', route('members.show', $ada->user->user_ref)));
        $this->get(route('members.show', $ada->user->user_ref))->assertInertia(fn (Assert $page) => $page
            ->where('member.is_me', true)
            ->where('member.hidden', ['details' => true, 'cv' => false, 'no_cv' => true]));

        // A CV uploaded but not shared is named as hidden.
        $this->post(route('membership.profile.cv.store'), ['cv' => UploadedFile::fake()->createWithContent('Ada CV.pdf', '%PDF-1.7 ada')]);
        $ada->user->researchProfile()->update(['show_details' => true]);
        $this->get(route('members.show', $ada->user->user_ref))->assertInertia(fn (Assert $page) => $page
            ->where('member.hidden', ['details' => false, 'cv' => true, 'no_cv' => false]));
    }
}
