<?php

namespace Tests\Feature\Membership;

use App\Enums\Membership\Grade;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VerifyMemberTest extends TestCase
{
    use RefreshDatabase;

    private function member(array $membership = [], array $user = []): Membership
    {
        // Given values first: + keeps the left-hand side.
        return Membership::query()->create($membership + [
            'user_id' => User::factory()->create($user + ['first_name' => 'Adaeze', 'last_name' => 'Adé-Bayo'])->id,
            'grade' => Grade::Member, 'grade_since' => '2026-11-01', 'joined_on' => '2026-11-01',
            'number' => 'OASIS/MEM/2026/0012', 'activated_at' => now(),
        ]);
    }

    public function test_every_membership_gets_a_code_that_is_not_its_number(): void
    {
        $a = $this->member();
        $b = $this->member(['number' => 'OASIS/MEM/2026/0013']);

        $this->assertMatchesRegularExpression('/^[a-z0-9]{32}$/', $a->verify_code);
        $this->assertNotSame($a->verify_code, $b->verify_code);
        $this->assertStringEndsWith('/verify/'.$a->verify_code, $a->verifyUrl());
    }

    public function test_the_qr_link_shows_who_they_are_and_whether_they_are_current(): void
    {
        $member = $this->member();

        $this->get(route('verify.show', $member->verify_code))
            ->assertOk()
            ->assertSee('Current member')
            ->assertSee('Adaeze Adé-Bayo')
            ->assertSee('OASIS/MEM/2026/0012')
            ->assertSee('Joined')
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false);

        // A grade reached after joining gets its own line, never a second "Member since".
        $member->forceFill(['grade_since' => '2026-11-01', 'joined_on' => '2024-05-14'])->save();
        $this->get(route('verify.show', $member->verify_code))->assertSee('On the Member grade since')->assertDontSee('Member since');

        $member->forceFill(['lapsed_at' => now()])->save();
        $this->get(route('verify.show', $member->verify_code))->assertSee('Membership lapsed')->assertDontSee('Current member');

        $member->forceFill(['lapsed_at' => null, 'activated_at' => null])->save();
        $this->get(route('verify.show', $member->verify_code))->assertSee('Not a current member');
    }

    public function test_no_check_without_a_number_or_with_a_made_up_code(): void
    {
        $waiting = $this->member(['number' => null, 'activated_at' => null]);

        $this->get(route('verify.show', $waiting->verify_code))->assertNotFound();
        $this->get('/verify/'.str_repeat('a', 32))->assertNotFound()->assertSee('No record')->assertSee('Check by number and surname');
    }

    public function test_a_number_needs_the_surname_and_both_are_forgiving_about_how_they_are_typed(): void
    {
        $member = $this->member();

        $this->get(route('verify'))->assertOk()->assertSee('Verify a member');

        // Short form, lower case, spaces; surname without the accent or hyphen.
        $this->post(route('verify.lookup'), ['number' => ' mem/2026/12 ', 'surname' => 'adebayo'])
            ->assertRedirect(route('verify.show', $member->verify_code));

        // A right number with a wrong surname gets the same answer as a wrong number.
        $wrongName = $this->from(route('verify'))->post(route('verify.lookup'), ['number' => 'OASIS/MEM/2026/0012', 'surname' => 'Okafor']);
        $wrongNumber = $this->from(route('verify'))->post(route('verify.lookup'), ['number' => 'OASIS/MEM/2026/0099', 'surname' => 'Adé-Bayo']);
        foreach ([$wrongName, $wrongNumber] as $response) {
            $response->assertRedirect(route('verify'))
                ->assertSessionHasErrors(['lookup' => 'No member matches that number and surname. Check both against their card or certificate.']);
        }

        $this->from(route('verify'))->post(route('verify.lookup'), [])->assertSessionHasErrors(['number', 'surname']);
    }

    public function test_lookups_are_limited(): void
    {
        $this->member();

        for ($i = 0; $i < 10; $i++) {
            $this->post(route('verify.lookup'), ['number' => 'OASIS/MEM/2026/0'.(100 + $i), 'surname' => 'X']);
        }

        $this->post(route('verify.lookup'), ['number' => 'OASIS/MEM/2026/0012', 'surname' => 'Adé-Bayo'])->assertStatus(429);
    }

    public function test_the_footer_links_to_the_check(): void
    {
        $this->get(route('privacy'))->assertSee(route('verify'), false)->assertSee('Verify a member');
    }
}
