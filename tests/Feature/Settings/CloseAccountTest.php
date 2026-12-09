<?php

namespace Tests\Feature\Settings;

use App\Enums\Account\PaymentMethod;
use App\Enums\Membership\Grade;
use App\Models\Charge;
use App\Models\CpdEntry;
use App\Models\Membership;
use App\Models\ServiceRequest;
use App\Models\State;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Privacy policy answers (2026-12-08): deleting an account keeps the
 * register entry and the payment records, so someone with either has their
 * account closed instead: only their name stays, everything else goes.
 */
class CloseAccountTest extends TestCase
{
    use RefreshDatabase;

    private function member(): array
    {
        $user = User::factory()->create(['first_name' => 'Ada', 'last_name' => 'Obi']);
        $membership = Membership::query()->create([
            'user_id' => $user->id, 'grade' => Grade::Member, 'joined_on' => '2025-01-10',
            'number' => 'OASIS/MEM/2025/0001', 'activated_at' => now()->subYear(),
        ]);
        $paid = Charge::query()->create(['user_id' => $user->id, 'membership_id' => $membership->id, 'kind' => 'induction', 'grade' => 'member', 'amount' => 20000]);
        $paid->payments()->create(['user_id' => $user->id, 'receipt_number' => 'OASIS/RCT/2025/00001', 'amount' => 20000, 'method' => PaymentMethod::Cash, 'paid_on' => '2025-01-10']);
        Charge::query()->create(['user_id' => $user->id, 'membership_id' => $membership->id, 'kind' => 'subscription', 'year' => 2026, 'amount' => 10000]);

        return [$user, $membership];
    }

    public function test_a_member_s_account_is_closed_keeping_the_register_entry_and_payments(): void
    {
        [$user, $membership] = $this->member();
        CpdEntry::query()->forceCreate(['user_id' => $user->id, 'title' => 'Ethics course', 'activity_on' => '2026-11-20', 'hours' => 3]);
        $state = State::query()->where('slug', 'lagos')->firstOrFail();
        $state->forceFill(['coordinator_id' => $membership->id])->save();

        $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password'])->assertSessionHasNoErrors();

        $this->assertGuest();
        $closed = $user->fresh();
        $this->assertTrue($closed->isClosed());
        $this->assertSame('Ada Obi', $closed->name);
        $this->assertSame("closed-{$user->id}@closed.invalid", $closed->email);
        $this->assertNull($closed->profile);
        $this->assertSame(0, CpdEntry::query()->where('user_id', $user->id)->count());

        $membership->refresh();
        $this->assertTrue($membership->hasLeft());
        $this->assertSame('not_current', $membership->standing());
        $this->assertSame('Left', $membership->statusLabel());
        $this->assertNull($state->fresh()->coordinator_id);

        // The paid charge stays; the unpaid one is cancelled.
        $this->assertSame(1, DB::table('payments')->where('user_id', $user->id)->count());
        $this->assertNotNull(Charge::query()->where('kind', 'subscription')->sole()->cancelled_at);

        // They can never sign in with the old address.
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
        $this->assertGuest();
    }

    public function test_the_public_check_shows_a_closed_account_as_not_current(): void
    {
        [$user, $membership] = $this->member();
        $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password']);

        $this->get(route('verify.show', $membership->verify_code))->assertOk()->assertSee('Not a current member')->assertSee('Obi');
    }

    public function test_a_closed_account_gets_no_more_emails_or_subscriptions(): void
    {
        Notification::fake();
        [$user] = $this->member();
        $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password']);
        $chargesBefore = Charge::query()->count();

        CarbonImmutable::setTestNow(now()->addYears(2));
        $this->artisan('membership:subscriptions')->assertSuccessful();
        CarbonImmutable::setTestNow();

        $this->assertSame($chargesBefore, Charge::query()->count());
        Notification::assertNothingSentTo($user->fresh());
    }

    public function test_open_service_requests_are_withdrawn_and_kept(): void
    {
        [$user] = $this->member();
        $request = ServiceRequest::query()->forceCreate(['user_id' => $user->id, 'service' => 'digitisation', 'details' => 'Forty reports to scan.', 'status' => 'sent']);

        $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password']);

        $request->refresh();
        $this->assertSame('withdrawn', $request->status->value);
        $this->assertNotNull($request->closed_at);
    }

    public function test_someone_with_nothing_to_keep_is_deleted_outright(): void
    {
        $user = User::factory()->create();
        // Awaiting the induction fee: no number, nothing paid.
        Membership::query()->create(['user_id' => $user->id, 'grade' => Grade::Member, 'joined_on' => '2026-11-01']);

        $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password']);

        $this->assertNull($user->fresh());
        $this->assertSame(0, Membership::query()->count());
    }

    public function test_the_register_shows_a_closed_account_as_left(): void
    {
        [$user] = $this->member();
        $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password']);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route('admin.members.index'))->assertInertia(fn ($page) => $page
            ->where('members.data.0.email', 'Account closed')
            ->where('members.data.0.status', 'Left')
            ->where('counts.lapsed', 0));
    }

    public function test_the_settings_page_says_what_deleting_would_do_to_their_own_records(): void
    {
        [$user] = $this->member();
        CpdEntry::query()->forceCreate(['user_id' => $user->id, 'title' => 'Ethics course', 'activity_on' => '2026-11-20', 'hours' => 3]);

        // Closed: the register entry and the payment stay; the unpaid subscription is cancelled.
        $this->actingAs($user)->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page
            ->where('removal.closes', true)
            ->where('removal.number', 'OASIS/MEM/2025/0001')
            ->where('removal.kept.payments', 1)
            ->where('removal.deleted.cpd_entries', 1)
            ->where('removal.deleted.unpaid_fees', 1)
            ->missing('removal.deleted.feed_posts'));

        // Nothing to keep: deleted outright, nothing listed as kept.
        $this->actingAs(User::factory()->create())->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page
            ->where('removal.closes', false)
            ->where('removal.number', null)
            ->where('removal.kept', []));
    }
}
