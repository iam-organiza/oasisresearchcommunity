<?php

namespace Tests\Feature\Api;

use App\Enums\Membership\Grade;
use App\Models\MemberCheck;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class JournalsMemberCheckTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'a-shared-secret-for-tests';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.journals.secret' => self::SECRET]);
    }

    /**
     * Sends a check as Journals' server would: the raw JSON body, signed with the shared secret.
     *
     * @param  array<string, mixed>  $data
     */
    private function check(array $data, ?string $secret = self::SECRET, ?int $timestamp = null): TestResponse
    {
        $body = (string) json_encode($data);
        $timestamp ??= time();

        return $this->call('POST', '/api/journals/member-check', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_OASIS_TIMESTAMP' => (string) $timestamp,
            'HTTP_X_OASIS_SIGNATURE' => hash_hmac('sha256', $timestamp."\n".$body, (string) $secret),
        ], $body);
    }

    private function member(array $membership = []): Membership
    {
        // Given values first: + keeps the left-hand side.
        return Membership::query()->create($membership + [
            'user_id' => User::factory()->create(['first_name' => 'Tunde', 'last_name' => 'Bello', 'email' => 'tunde@example.com'])->id,
            'grade' => Grade::Member, 'grade_since' => '2026-11-01', 'joined_on' => '2026-11-01',
            'number' => 'OASIS/MEM/2026/0007', 'activated_at' => now(),
        ]);
    }

    public function test_a_current_member_is_found_by_email_and_only_the_needed_facts_go_back(): void
    {
        $member = $this->member();

        $this->check(['email' => 'TUNDE@example.com', 'reference' => 'ART-123'])
            ->assertOk()
            ->assertJson(['member' => true, 'current' => true, 'number' => 'OASIS/MEM/2026/0007', 'grade' => 'Member'])
            ->assertJsonStructure(['member', 'current', 'number', 'grade', 'checked_at'])
            ->assertJsonMissingPath('name')
            ->assertJsonMissingPath('email');

        $logged = MemberCheck::query()->sole();
        $this->assertSame(['journals', 'email', $member->id, true, 'ART-123'], [$logged->source, $logged->matched_by, $logged->membership_id, $logged->current, $logged->reference]);
    }

    public function test_a_number_needs_the_surname_and_lapsed_members_are_not_current(): void
    {
        $this->member(['lapsed_at' => now()]);

        $this->check(['number' => 'mem/2026/7', 'surname' => 'bello'])
            ->assertOk()->assertJson(['member' => true, 'current' => false, 'grade' => 'Member']);

        $this->check(['number' => 'OASIS/MEM/2026/0007', 'surname' => 'Okafor'])
            ->assertOk()->assertJson(['member' => false, 'current' => false, 'number' => null, 'grade' => null]);

        $this->check(['number' => 'OASIS/MEM/2026/0007'])->assertStatus(422)->assertJsonValidationErrors('surname');
        $this->check([])->assertStatus(422)->assertJsonValidationErrors(['email', 'number']);
    }

    public function test_someone_without_a_number_is_not_on_the_register(): void
    {
        $this->member(['number' => null, 'activated_at' => null]);

        $this->check(['email' => 'tunde@example.com'])->assertOk()->assertJson(['member' => false, 'current' => false]);
        $this->assertSame('none', MemberCheck::query()->sole()->matched_by);
    }

    public function test_only_signed_recent_requests_get_an_answer(): void
    {
        $this->member();

        $this->check(['email' => 'tunde@example.com'], 'the-wrong-secret')->assertStatus(401);
        $this->check(['email' => 'tunde@example.com'], self::SECRET, time() - 600)->assertStatus(401);
        $this->postJson('/api/journals/member-check', ['email' => 'tunde@example.com'])->assertStatus(401);

        // Not set up on this server: nobody gets an answer.
        config(['services.journals.secret' => null]);
        $this->check(['email' => 'tunde@example.com'])->assertStatus(503);

        $this->assertSame(0, MemberCheck::query()->count());
    }

    public function test_checks_are_limited(): void
    {
        for ($i = 0; $i < 60; $i++) {
            $this->check(['email' => "nobody{$i}@example.com"])->assertOk();
        }

        $this->check(['email' => 'tunde@example.com'])->assertStatus(429);
    }
}
