<?php

namespace Tests\Feature\Membership;

use App\Enums\Membership\Grade;
use App\Membership\Qr;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CertificateTest extends TestCase
{
    use RefreshDatabase;

    private function member(array $membership = []): Membership
    {
        // Given values first: + keeps the left-hand side.
        return Membership::query()->create($membership + [
            'user_id' => User::factory()->create(['first_name' => 'Ngozi', 'last_name' => 'Eze'])->id,
            'grade' => Grade::Fellow, 'grade_since' => '2027-03-01', 'joined_on' => '2026-11-01',
            'number' => 'OASIS/FEL/2026/0003', 'activated_at' => now(),
        ]);
    }

    public function test_the_certificate_and_card_show_the_member_and_a_qr_code_for_their_check(): void
    {
        $member = $this->member();
        $this->actingAs($member->user);

        $this->get(route('membership.certificate'))
            ->assertOk()
            ->assertSee('Certificate of Membership')
            // The print panel: settings to choose and the member's own check link to copy.
            ->assertSee('In the print window, choose')
            ->assertSee('value="'.$member->verifyUrl().'"', false)
            ->assertSee('Ngozi Eze')
            ->assertSee('Fellow')
            ->assertSee('OASIS/FEL/2026/0003')
            ->assertSee('1 November 2026')
            ->assertSee('Fellow since')
            ->assertSee('<svg', false)
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertDontSee('NOT CURRENT');

        $this->get(route('membership.card'))
            ->assertOk()
            ->assertSee('Member card')
            // The card's panel: show it full screen, print at 100%, and the check link.
            ->assertSee('Show the card')
            ->assertSee('not "fit to page"', false)
            ->assertSee('value="'.$member->verifyUrl().'"', false)
            ->assertSee('Ngozi Eze')
            ->assertSee('OASIS/FEL/2026/0003')
            ->assertDontSee('Not current');

        // The QR carries the public check address, which opens.
        $this->assertStringContainsString('<svg', Qr::svg($member->verifyUrl()));
        $this->get($member->verifyUrl())->assertOk()->assertSee('Current member');
    }

    public function test_a_membership_that_is_not_current_says_so_on_both(): void
    {
        $member = $this->member(['lapsed_at' => now()]);
        $this->actingAs($member->user);

        $this->get(route('membership.certificate'))->assertOk()->assertSee('NOT CURRENT')->assertSee('Your membership is not current');
        $this->get(route('membership.card'))->assertOk()->assertSee('Not current');
    }

    public function test_no_number_means_no_certificate_and_my_membership_links_them_once_there_is_one(): void
    {
        $waiting = $this->member(['number' => null, 'activated_at' => null]);
        $this->actingAs($waiting->user);

        $this->get(route('membership.certificate'))->assertRedirect(route('membership.show'));
        $this->get(route('membership.card'))->assertRedirect(route('membership.show'));
        $this->get(route('membership.show'))->assertInertia(fn (Assert $page) => $page->where('membership.documents', null));

        $waiting->forceFill(['number' => 'OASIS/FEL/2026/0004', 'activated_at' => now()])->save();
        $this->get(route('membership.show'))->assertInertia(fn (Assert $page) => $page
            ->where('membership.documents.certificate', route('membership.certificate'))
            ->where('membership.documents.card', route('membership.card')));
    }

    public function test_guests_and_people_without_a_membership_get_none(): void
    {
        $this->get(route('membership.certificate'))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create())->get(route('membership.card'))->assertRedirect(route('membership.show'));
    }
}
