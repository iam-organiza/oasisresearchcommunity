<?php

namespace Tests\Feature\Membership;

use App\Enums\Membership\Grade;
use App\Enums\UserRole;
use App\Models\Membership;
use App\Models\PrepMaterial;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Study materials (2026-12-29): the exam prep materials for current members
 * and admins at any time; locked, never hidden, for anyone else.
 */
class StudyMaterialsTest extends TestCase
{
    use RefreshDatabase;

    private function member(array $fields = []): User
    {
        $user = User::factory()->create();
        Membership::query()->create($fields + [
            'user_id' => $user->id, 'grade' => Grade::Member, 'joined_on' => '2026-11-01',
            'number' => 'OASIS/MEM/2026/0001', 'activated_at' => now(),
        ]);

        return $user;
    }

    private function file(): PrepMaterial
    {
        return PrepMaterial::query()->create([
            'title' => 'Methodology primer', 'area' => 'methodology',
            'path' => UploadedFile::fake()->create('primer.pdf', 100, 'application/pdf')->store('prep-materials', 'local'),
            'original_name' => 'primer.pdf', 'mime_type' => 'application/pdf', 'size' => 100,
        ]);
    }

    public function test_a_current_member_sees_the_published_materials_and_downloads_the_files(): void
    {
        Storage::fake('local');
        $file = $this->file();
        PrepMaterial::query()->create(['title' => 'Reading list', 'url' => 'https://example.test/reading']);
        PrepMaterial::query()->create(['title' => 'Draft guide', 'url' => 'https://example.test/draft', 'published' => false]);
        $member = $this->member();

        $this->actingAs($member)->get(route('membership.study-materials'))->assertInertia(fn (Assert $page) => $page
            ->component('membership/study-materials')
            ->has('materials', 2)
            // General ones first.
            ->where('materials.0.title', 'Reading list')
            ->where('materials.0.area', 'All areas')
            ->where('materials.1.url', route('membership.exam.material', $file))
            ->where('materials.1.is_file', true));

        $this->actingAs($member)->get(route('membership.exam.material', $file))->assertOk()->assertDownload('primer.pdf');
        $file->update(['published' => false]);
        $this->actingAs($member)->get(route('membership.exam.material', $file))->assertNotFound();
    }

    public function test_an_admin_without_a_membership_sees_them_too(): void
    {
        Storage::fake('local');
        $file = $this->file();
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $this->actingAs($admin)->get(route('membership.study-materials'))->assertInertia(fn (Assert $page) => $page
            ->component('membership/study-materials')
            ->has('materials', 1));
        $this->actingAs($admin)->get(route('membership.exam.material', $file))->assertOk();
    }

    public function test_anyone_else_sees_the_page_locked_and_cannot_download(): void
    {
        $this->get(route('membership.study-materials'))->assertRedirect(route('login'));

        Storage::fake('local');
        $file = $this->file();
        PrepMaterial::query()->create(['title' => 'Hidden', 'url' => 'https://example.test/h', 'published' => false]);
        $lapsed = $this->member(['lapsed_at' => now()]);

        foreach ([User::factory()->create(), $lapsed] as $user) {
            $this->actingAs($user)->get(route('membership.study-materials'))->assertInertia(fn (Assert $page) => $page
                ->component('membership/locked')
                ->where('feature', 'materials')
                ->where('facts.materials', 1)
                ->missing('materials'));
            $this->actingAs($user)->get(route('membership.exam.material', $file))->assertNotFound();
        }
    }
}
