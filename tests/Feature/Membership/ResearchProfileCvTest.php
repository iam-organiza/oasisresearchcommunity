<?php

namespace Tests\Feature\Membership;

use App\Enums\Membership\DocumentKind;
use App\Enums\Membership\Grade;
use App\Enums\Membership\Route;
use App\Membership\ResearchProfiles;
use App\Models\Membership;
use App\Models\ResearchProfile;
use App\Models\State;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The CV and links on a member's research profile (phase 2, P2-2b).
 */
class ResearchProfileCvTest extends TestCase
{
    use RefreshDatabase;

    private int $numbers = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function member(?User $user = null, ?int $applicationId = null): Membership
    {
        return Membership::query()->create([
            'user_id' => ($user ?? User::factory()->create())->id,
            'membership_application_id' => $applicationId,
            'grade' => Grade::Member, 'joined_on' => '2026-11-01',
            'number' => sprintf('OASIS/MEM/2026/%04d', ++$this->numbers), 'activated_at' => now(),
        ]);
    }

    private function pdf(string $name = 'Ada Obi CV.pdf', int $kilobytes = 40): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, '%PDF-1.7'."\n".str_repeat('x', $kilobytes * 1024));
    }

    /**
     * @return array<string, mixed>
     */
    private function profileForm(array $overrides = []): array
    {
        return [
            'institution' => 'Federal University Lafia', 'position' => 'Lecturer II',
            'listed' => true, 'show_details' => true, 'share_cv' => true,
            'links' => ['scholar' => '', 'researchgate' => '', 'linkedin' => '', 'website' => ''],
            'publications' => [],
            ...$overrides,
        ];
    }

    public function test_a_member_uploads_replaces_downloads_and_removes_their_cv(): void
    {
        $member = $this->member();
        $this->actingAs($member->user);

        $this->post(route('membership.profile.cv.store'), ['cv' => $this->pdf()])->assertSessionHasNoErrors();
        $profile = $member->user->researchProfile()->first();
        $first = $profile->cv_path;
        Storage::disk('local')->assertExists($first);
        $this->assertStringStartsWith("members/{$member->user_id}/cv-", $first);
        $this->assertSame('Ada Obi CV.pdf', $profile->cv_name);

        $this->get(route('membership.profile.cv'))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertDownload('Ada Obi CV.pdf');

        // Replacing deletes the old file.
        $this->post(route('membership.profile.cv.store'), ['cv' => $this->pdf('cv-2026.pdf')])->assertSessionHasNoErrors();
        $profile->refresh();
        Storage::disk('local')->assertMissing($first);
        Storage::disk('local')->assertExists($profile->cv_path);

        $this->get(route('membership.profile'))->assertInertia(fn (Assert $page) => $page
            ->where('cv.name', 'cv-2026.pdf')
            ->where('cv.url', route('membership.profile.cv'))
            ->where('application_cv', false));

        $path = $profile->cv_path;
        $profile->forceFill(['share_cv' => true])->save();
        $this->delete(route('membership.profile.cv.destroy'))->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($path);
        $profile->refresh();
        $this->assertNull($profile->cv_path);
        $this->assertFalse($profile->share_cv);
        $this->get(route('membership.profile.cv'))->assertNotFound();
    }

    public function test_only_real_pdfs_up_to_five_megabytes_are_taken(): void
    {
        $this->actingAs($this->member()->user);

        $this->post(route('membership.profile.cv.store'), ['cv' => UploadedFile::fake()->createWithContent('cv.pdf', 'Not really a PDF at all')])
            ->assertSessionHasErrors(['cv' => 'Upload your CV as a PDF.']);
        $this->post(route('membership.profile.cv.store'), ['cv' => UploadedFile::fake()->image('cv.png')])
            ->assertSessionHasErrors(['cv' => 'Upload your CV as a PDF.']);
        $this->post(route('membership.profile.cv.store'), ['cv' => $this->pdf(kilobytes: 5200)])
            ->assertSessionHasErrors(['cv' => 'Your CV must be 5 MB or smaller.']);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_the_cv_from_their_application_is_copied_and_the_original_stays(): void
    {
        $user = User::factory()->create();
        $application = $user->membershipApplications()->create([
            'phone' => '08030000000', 'state_id' => State::query()->value('id'), 'city' => 'Lafia',
            'grade' => Grade::Member, 'highest_qualification' => 'masters', 'current_role' => 'Lecturer II',
            'institution' => 'Federal University Lafia', 'years_experience' => 3, 'claimed_areas' => ['methodology'],
            'route' => Route::CertificationProgramme, 'induction_event' => 'conference', 'induction_status' => 'will_attend',
        ]);
        Storage::disk('local')->put("applications/{$application->id}/cv.pdf", '%PDF-1.4 application copy');
        $application->documents()->create(['kind' => DocumentKind::Cv, 'path' => "applications/{$application->id}/cv.pdf", 'original_name' => 'My CV.pdf', 'mime_type' => 'application/pdf', 'size' => 25]);
        $member = $this->member($user, $application->id);
        $this->actingAs($user);

        $this->get(route('membership.profile'))->assertInertia(fn (Assert $page) => $page->where('application_cv', true)->where('cv', null));
        $this->post(route('membership.profile.cv.copy'))->assertSessionHasNoErrors();

        $profile = $member->user->researchProfile()->first();
        $this->assertSame('%PDF-1.4 application copy', Storage::disk('local')->get($profile->cv_path));
        $this->assertSame('My CV.pdf', $profile->cv_name);
        Storage::disk('local')->assertExists("applications/{$application->id}/cv.pdf");
    }

    public function test_without_a_pdf_on_their_application_there_is_nothing_to_copy(): void
    {
        $this->actingAs($this->member()->user);

        $this->post(route('membership.profile.cv.copy'))->assertSessionHasErrors(['cv' => 'There is no PDF CV on your application to use.']);
    }

    public function test_sharing_the_cv_needs_a_cv_a_listing_and_the_details_shown(): void
    {
        $member = $this->member();
        $this->actingAs($member->user);

        // No CV yet: the tick does not stick.
        $this->put(route('membership.profile.update'), $this->profileForm())->assertSessionHasNoErrors();
        $this->assertFalse($member->user->researchProfile()->first()->share_cv);

        $this->post(route('membership.profile.cv.store'), ['cv' => $this->pdf()]);
        $this->put(route('membership.profile.update'), $this->profileForm())->assertSessionHasNoErrors();
        $profile = $member->user->researchProfile()->first();
        $this->assertTrue($profile->share_cv);
        $this->assertTrue($profile->cvShared());

        $this->put(route('membership.profile.update'), $this->profileForm(['show_details' => false]));
        $this->assertFalse($member->user->researchProfile()->first()->share_cv);
    }

    public function test_links_must_be_on_their_own_site_and_get_https(): void
    {
        $member = $this->member();
        $this->actingAs($member->user);

        $this->put(route('membership.profile.update'), $this->profileForm(['links' => [
            'scholar' => 'scholar.google.com.ng/citations?user=abc123',
            'researchgate' => 'http://www.researchgate.net/profile/Ada-Obi',
            'linkedin' => 'https://ng.linkedin.com/in/ada-obi',
            'website' => 'ada-obi.example.org',
        ]]))->assertSessionHasNoErrors();
        $this->assertSame([
            'scholar' => 'https://scholar.google.com.ng/citations?user=abc123',
            'researchgate' => 'https://www.researchgate.net/profile/Ada-Obi',
            'linkedin' => 'https://ng.linkedin.com/in/ada-obi',
            'website' => 'https://ada-obi.example.org',
        ], $member->user->researchProfile()->first()->links);

        $this->put(route('membership.profile.update'), $this->profileForm(['links' => [
            'scholar' => 'https://scholar.evil.example/x',
            'researchgate' => '',
            'linkedin' => 'https://linkedin.com.evil.example/in/x',
            'website' => 'javascript:alert(1)',
        ]]))->assertSessionHasErrors([
            'links.scholar' => 'Enter the address of your Google Scholar page.',
            'links.linkedin' => 'Enter the address of your LinkedIn page.',
            'links.website' => 'Enter a full web address, such as https://example.org.',
        ]);

        $this->assertNull(ResearchProfiles::link('researchgate', 'https://notresearchgate.net/x'));
    }

    public function test_deleting_the_account_deletes_the_cv_file(): void
    {
        $member = $this->member();
        $this->actingAs($member->user)->post(route('membership.profile.cv.store'), ['cv' => $this->pdf()]);
        $path = $member->user->researchProfile()->first()->cv_path;
        Storage::disk('local')->assertExists($path);

        $member->user->delete();

        Storage::disk('local')->assertMissing($path);
        $this->assertSame(0, ResearchProfile::query()->count());
    }

    public function test_only_members_have_a_cv(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post(route('membership.profile.cv.store'), ['cv' => $this->pdf()])->assertForbidden();
        $this->get(route('membership.profile.cv'))->assertForbidden();
    }
}
