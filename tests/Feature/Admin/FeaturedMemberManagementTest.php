<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\FeaturedMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FeaturedMemberManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('media');
    }

    private function staff(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => UserRole::Admin])->save();

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        return [
            'title' => 'Dr.',
            'first_name' => 'Christy',
            'last_name' => 'Zwingina',
            'position' => 'Fellow',
            'job_description' => "Dean, Faculty of Administration\nBingham University, Karu",
        ];
    }

    public function test_members_cannot_manage_featured_members(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('admin.featured-members.index'))->assertForbidden();
        $this->post(route('admin.featured-members.store'), $this->payload())->assertForbidden();
        $this->assertSame(0, FeaturedMember::count());
    }

    public function test_staff_can_add_a_featured_member_who_then_shows_on_the_landing_page(): void
    {
        $this->actingAs($this->staff());
        $this->get(route('admin.featured-members.index'))->assertOk();
        $this->get(route('admin.featured-members.create'))->assertOk();

        $this->post(route('admin.featured-members.store'), $this->payload() + [
            'avatar_file' => UploadedFile::fake()->image('christy.jpg'),
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.featured-members.index'));

        $member = FeaturedMember::firstOrFail();
        $this->assertSame('Dr. Christy Zwingina', $member->full_name);
        $this->assertStringStartsWith('assets/media/avatars/avatar_', (string) $member->avatar);
        Storage::disk('media')->assertExists(str_replace('assets/media/', '', (string) $member->avatar));
        $this->get(route('home'))->assertSee('Dr. Christy Zwingina');
    }

    public function test_a_new_featured_member_needs_a_name_grade_and_photo(): void
    {
        $this->actingAs($this->staff())
            ->post(route('admin.featured-members.store'), [])
            ->assertSessionHasErrors(['first_name', 'last_name', 'position', 'avatar_file']);
    }

    public function test_staff_can_edit_without_replacing_the_photo_and_remove_a_member(): void
    {
        $member = FeaturedMember::create($this->payload() + ['avatar' => 'assets/media/avatars/old.jpg']);
        $this->actingAs($this->staff());

        $this->get(route('admin.featured-members.edit', $member))->assertOk();
        $this->put(route('admin.featured-members.update', $member), ['position' => 'Senior Member'] + $this->payload())
            ->assertSessionHasNoErrors();

        $member->refresh();
        $this->assertSame('Senior Member', $member->position);
        $this->assertSame('assets/media/avatars/old.jpg', $member->avatar);

        $this->delete(route('admin.featured-members.destroy', $member))->assertRedirect();
        $this->assertSame(0, FeaturedMember::count());
    }

    /**
     * @param  list<string>  $names
     * @return list<FeaturedMember>
     */
    private function members(array $names): array
    {
        return array_map(fn (string $name) => FeaturedMember::create([
            'first_name' => $name, 'last_name' => 'Okoro', 'position' => 'Fellow', 'avatar' => 'assets/media/avatars/a.jpg',
        ]), $names);
    }

    public function test_new_members_join_the_end_and_can_be_moved(): void
    {
        [$ada, $bola, $chi] = $this->members(['Ada', 'Bola', 'Chi']);
        $this->assertSame([1, 2, 3], [$ada->sort_order, $bola->sort_order, $chi->sort_order]);
        $this->actingAs($this->staff());

        $this->patch(route('admin.featured-members.move', $chi), ['direction' => 'up'])->assertRedirect();
        $this->assertSame(['Ada', 'Chi', 'Bola'], FeaturedMember::ordered()->pluck('first_name')->all());

        $this->patch(route('admin.featured-members.move', $ada), ['direction' => 'down']);
        $this->assertSame(['Chi', 'Ada', 'Bola'], FeaturedMember::ordered()->pluck('first_name')->all());

        // Already first: nothing changes.
        $this->patch(route('admin.featured-members.move', $chi), ['direction' => 'up']);
        $this->assertSame(['Chi', 'Ada', 'Bola'], FeaturedMember::ordered()->pluck('first_name')->all());

        // The home page follows the order.
        $this->get(route('home'))->assertSeeInOrder(['Chi Okoro', 'Ada Okoro', 'Bola Okoro']);
    }

    public function test_a_hidden_member_leaves_the_home_page_but_is_kept(): void
    {
        [$ada, $bola] = $this->members(['Ada', 'Bola']);
        $this->actingAs($this->staff());

        $this->patch(route('admin.featured-members.visibility', $bola), ['is_visible' => false])
            ->assertSessionHas('inertia.flash_data.toast.message', 'Bola Okoro is hidden from the home page. Nothing is deleted.')
            ->assertSessionHas('inertia.flash_data.toast.undo.data', ['is_visible' => true]);

        $this->assertFalse($bola->refresh()->is_visible);
        $this->get(route('home'))->assertSee('Ada Okoro')->assertDontSee('Bola Okoro');

        // Undo puts her back and says so, without another Undo.
        $this->patch(route('admin.featured-members.visibility', $bola), ['is_visible' => true, 'undoing' => true])
            ->assertSessionHas('inertia.flash_data.toast.message', 'Undone: Bola Okoro is on the home page again.')
            ->assertSessionMissing('inertia.flash_data.toast.undo');
        $this->assertTrue($bola->refresh()->is_visible);
        $this->patch(route('admin.featured-members.visibility', $bola), ['is_visible' => false]);
        $this->get(route('home'))->assertDontSee('Bola Okoro');
        $this->get(route('admin.featured-members.index'))->assertOk();
        $this->assertSame(2, FeaturedMember::count());

        // The edit form can bring them back.
        $this->put(route('admin.featured-members.update', $bola), ['first_name' => 'Bola', 'last_name' => 'Okoro', 'position' => 'Fellow', 'is_visible' => true])
            ->assertSessionHasNoErrors();
        $this->get(route('home'))->assertSee('Bola Okoro');
    }

    public function test_editors_find_featured_members_under_website(): void
    {
        $editor = User::factory()->create();
        $editor->forceFill(['role' => UserRole::Editor])->save();

        $this->actingAs($editor)->get(route('admin.featured-members.index'))->assertOk();
    }
}
