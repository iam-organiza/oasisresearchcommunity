<?php

namespace Tests\Feature\Settings;

use App\Enums\Membership\Grade;
use App\Membership\ResearchProfiles;
use App\Models\Membership;
use App\Models\MembershipApplication;
use App\Models\UpgradeRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Deleting an account takes the person's private files with it, not only
 * the database rows: a cascade skips each model's own clean-up, so the
 * files used to stay on disk (found 2026-12-01).
 */
class DeleteAccountFilesTest extends TestCase
{
    use RefreshDatabase;

    public function test_deleting_the_account_deletes_every_private_file(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $application = MembershipApplication::query()->forceCreate(['user_id' => $user->id, 'status' => 'approved']);
        Storage::disk('local')->put('applications/cv.pdf', '%PDF-1.4 cv');
        $application->documents()->create(['kind' => 'cv', 'path' => 'applications/cv.pdf', 'original_name' => 'cv.pdf', 'mime_type' => 'application/pdf', 'size' => 11]);

        $membership = Membership::query()->create(['user_id' => $user->id, 'grade' => Grade::Member, 'joined_on' => '2026-11-01', 'number' => 'OASIS/MEM/2026/0001', 'activated_at' => now()]);
        $upgrade = UpgradeRequest::query()->create(['membership_id' => $membership->id, 'user_id' => $user->id, 'current_grade' => Grade::Member, 'requested_grade' => Grade::Fellow, 'reason' => 'Five years of research.']);
        Storage::disk('local')->put('upgrades/evidence.pdf', '%PDF-1.4 evidence');
        $upgrade->documents()->create(['path' => 'upgrades/evidence.pdf', 'original_name' => 'evidence.pdf', 'mime_type' => 'application/pdf', 'size' => 17]);

        Storage::disk('local')->put('cvs/profile.pdf', '%PDF-1.4 profile');
        ResearchProfiles::for($user)->forceFill(['cv_path' => 'cvs/profile.pdf', 'cv_name' => 'profile.pdf', 'cv_size' => 16])->save();

        // Someone else's file stays.
        Storage::disk('local')->put('applications/other.pdf', '%PDF-1.4 other');

        $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password'])->assertSessionHasNoErrors();

        // On the register, so the account is closed rather than deleted (CloseAccountTest).
        $this->assertTrue($user->fresh()->isClosed());
        Storage::disk('local')->assertMissing('applications/cv.pdf');
        Storage::disk('local')->assertMissing('upgrades/evidence.pdf');
        Storage::disk('local')->assertMissing('cvs/profile.pdf');
        Storage::disk('local')->assertExists('applications/other.pdf');
    }
}
