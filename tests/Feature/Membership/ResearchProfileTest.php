<?php

namespace Tests\Feature\Membership;

use App\Enums\Membership\Grade;
use App\Enums\Membership\Route;
use App\Membership\ResearchProfiles;
use App\Models\Membership;
use App\Models\MembershipApplication;
use App\Models\State;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The member's research profile (phase 2, P2-2).
 */
class ResearchProfileTest extends TestCase
{
    use RefreshDatabase;

    private int $numbers = 0;

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function application(User $user, array $overrides = []): MembershipApplication
    {
        $application = $user->membershipApplications()->create([
            'phone' => '08030000000',
            'state_id' => State::query()->where('slug', 'nasarawa')->value('id'),
            'city' => 'Lafia',
            'grade' => Grade::Member,
            'highest_qualification' => 'masters',
            'current_role' => 'Lecturer II',
            'institution' => 'Federal University Lafia',
            'department' => 'Sociology',
            'years_experience' => 3,
            'claimed_areas' => ['methodology'],
            'route' => Route::CertificationProgramme,
            'induction_event' => 'conference',
            'induction_status' => 'will_attend',
            'directory_consent' => true,
            ...$overrides,
        ]);
        $application->publications()->create(['title' => 'Farm credit in Nasarawa', 'venue' => 'OASIS Journal of Economics', 'year' => 2024, 'link' => 'https://doi.org/10.1000/abc', 'position' => 0]);
        $application->publications()->create(['title' => 'Survey design notes', 'venue' => 'Lafia Press', 'year' => 2022, 'position' => 1]);

        return $application;
    }

    private function member(?MembershipApplication $application = null, ?User $user = null): Membership
    {
        return Membership::query()->create([
            'user_id' => ($user ?? $application?->user ?? User::factory()->create())->id,
            'membership_application_id' => $application?->id,
            'grade' => Grade::Member, 'joined_on' => '2026-11-01',
            'number' => sprintf('OASIS/MEM/2026/%04d', ++$this->numbers), 'activated_at' => now(),
            'state_id' => State::query()->where('slug', 'nasarawa')->value('id'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function valid(array $overrides = []): array
    {
        return [
            'institution' => 'Nasarawa State University, Keffi',
            'department' => '',
            'position' => 'Senior Lecturer',
            'areas' => 'Maternal health, survey methods, maternal HEALTH, ',
            'orcid' => 'https://orcid.org/0000-0002-1825-0097',
            'bio' => 'I study access to maternal care in North Central Nigeria.',
            'listed' => true,
            'show_details' => true,
            'publications' => [
                ['title' => 'Antenatal visits in Keffi', 'venue' => 'OASIS Journal of Health', 'year' => '2025', 'link' => ''],
            ],
            ...$overrides,
        ];
    }

    public function test_a_new_members_profile_starts_from_their_application_and_consent(): void
    {
        $user = User::factory()->create();
        $member = $this->member($this->application($user));

        $profile = $member->user->researchProfile;
        $this->assertSame('Federal University Lafia', $profile->institution);
        $this->assertSame('Sociology', $profile->department);
        $this->assertSame('Lecturer II', $profile->position);
        $this->assertTrue($profile->listed);
        $this->assertFalse($profile->show_details);
        $this->assertSame(['Farm credit in Nasarawa', 'Survey design notes'], $member->user->publications->pluck('title')->all());

        $this->actingAs($member->user)->get(route('membership.profile'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('membership/profile')
                ->where('profile.institution', 'Federal University Lafia')
                ->where('profile.listed', true)
                ->where('profile.show_details', false)
                ->has('profile.publications', 2)
                ->where('profile.publications.0.year', '2024')
                ->where('member.grade', 'Member')
                ->where('member.chapter', 'Nasarawa'));
    }

    public function test_without_consent_or_an_application_they_start_unlisted(): void
    {
        $user = User::factory()->create();
        $withoutConsent = $this->member($this->application($user, ['directory_consent' => false]));
        $this->assertFalse($withoutConsent->user->researchProfile->listed);

        $addedByRegistrar = $this->member();
        $profile = $addedByRegistrar->user->researchProfile;
        $this->assertFalse($profile->listed);
        $this->assertNull($profile->institution);
        $this->assertCount(0, $addedByRegistrar->user->publications);
    }

    public function test_saving_tidies_the_areas_and_orcid_and_replaces_the_publications(): void
    {
        $member = $this->member($this->application(User::factory()->create()));

        $this->actingAs($member->user)->put(route('membership.profile.update'), $this->valid())
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $profile = $member->user->researchProfile()->first();
        $this->assertSame('Nasarawa State University, Keffi', $profile->institution);
        $this->assertNull($profile->department);
        $this->assertSame(['Maternal health', 'survey methods'], $profile->areas);
        $this->assertSame('0000-0002-1825-0097', $profile->orcid);
        $this->assertTrue($profile->show_details);
        $this->assertSame(['Antenatal visits in Keffi'], $member->user->publications()->pluck('title')->all());
    }

    public function test_details_only_show_inside_a_listing(): void
    {
        $member = $this->member();

        $this->actingAs($member->user)->put(route('membership.profile.update'), $this->valid(['listed' => false, 'show_details' => true]))
            ->assertSessionHasNoErrors();

        $profile = $member->user->researchProfile()->first();
        $this->assertFalse($profile->listed);
        $this->assertFalse($profile->show_details);
    }

    public function test_bad_answers_are_refused_with_plain_messages(): void
    {
        $member = $this->member();
        $this->actingAs($member->user);

        $this->put(route('membership.profile.update'), $this->valid(['orcid' => '0000-0002-1825-0098']))
            ->assertSessionHasErrors(['orcid' => 'That is not a valid ORCID iD. It looks like 0000-0002-1825-0097.']);
        $this->put(route('membership.profile.update'), $this->valid(['areas' => 'a, b, c, d, e, f, g, h, i']))
            ->assertSessionHasErrors(['areas' => 'List up to 8 areas.']);
        $this->put(route('membership.profile.update'), $this->valid(['institution' => '', 'bio' => str_repeat('x', 601)]))
            ->assertSessionHasErrors(['institution', 'bio']);
        $this->put(route('membership.profile.update'), $this->valid(['publications' => [['title' => 'X', 'venue' => 'Y', 'year' => now()->year + 1, 'link' => 'ftp://example.org/x']]]))
            ->assertSessionHasErrors(['publications.0.year', 'publications.0.link']);

        $this->assertNull($member->user->researchProfile()->first()->orcid);
    }

    public function test_anyone_signed_in_has_a_profile_and_the_cv_waits_for_the_register(): void
    {
        // Open to anyone signed in since 2026-12-01, filled in from the application they are working on.
        $applicant = User::factory()->create();
        MembershipApplication::query()->forceCreate(['user_id' => $applicant->id, 'status' => 'draft', 'institution' => 'University of Jos', 'current_role' => 'Research Fellow'])
            ->publications()->create(['title' => 'Malaria in pregnancy', 'venue' => 'Jos Journal of Medicine', 'year' => 2024]);

        $this->actingAs($applicant)->get(route('membership.profile'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('membership/profile')
            ->where('profile.institution', 'University of Jos')
            ->where('profile.position', 'Research Fellow')
            ->where('profile.publications.0.title', 'Malaria in pregnancy')
            ->where('member.grade', null)
            ->where('can_add_cv', false)
            ->where('is_current', false));
        $this->actingAs($applicant)->put(route('membership.profile.update'), $this->valid(['listed' => true]))->assertSessionHasNoErrors();
        $this->assertTrue($applicant->researchProfile()->first()->listed);

        // A CV is kept on the profile until removed, so it waits for the register.
        $this->actingAs($applicant)->post(route('membership.profile.cv.store'), [])->assertForbidden();
        // Listed, but not a current member: not in the directory.
        $this->actingAs($this->member()->user)->get(route('members.index'))
            ->assertInertia(fn (Assert $page) => $page->where('members.data', fn ($cards) => collect($cards)->every(fn ($card) => $card['name'] !== $applicant->name)));

        $this->actingAs($applicant)->get(route('membership.show'))->assertInertia(fn (Assert $page) => $page->where('auth.isMember', false));
        $this->actingAs($this->member()->user)->get(route('membership.show'))
            ->assertInertia(fn (Assert $page) => $page->where('auth.isMember', true));
    }

    public function test_orcid_ids_are_checked_with_their_check_digit(): void
    {
        $this->assertSame('0000-0002-1825-0097', ResearchProfiles::orcid('0000-0002-1825-0097'));
        $this->assertSame('0000-0001-5109-3700', ResearchProfiles::orcid('orcid.org/0000000151093700'));
        $this->assertSame('0000-0002-1694-233X', ResearchProfiles::orcid('0000-0002-1694-233x'));
        $this->assertNull(ResearchProfiles::orcid('0000-0002-1825-009'));
        $this->assertNull(ResearchProfiles::orcid('1234-5678-9012-3456'));
    }
}
