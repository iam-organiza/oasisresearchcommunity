<?php

namespace Tests\Feature\Privacy;

use App\Enums\Account\PaymentMethod;
use App\Enums\Membership\Grade;
use App\Models\Charge;
use App\Models\MemberCheck;
use App\Models\Membership;
use App\Models\ServiceRequest;
use App\Models\UpgradeRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The keeping periods from the privacy policy answers (2026-12-08).
 */
class PruneRecordsTest extends TestCase
{
    use RefreshDatabase;

    public function test_service_requests_go_6_years_after_they_close(): void
    {
        $user = User::factory()->create();
        $old = ServiceRequest::query()->forceCreate(['user_id' => $user->id, 'service' => 'digitisation', 'details' => 'Old.', 'status' => 'completed', 'closed_at' => now()->subYears(6)->subDay()]);
        $recent = ServiceRequest::query()->forceCreate(['user_id' => $user->id, 'service' => 'digitisation', 'details' => 'Recent.', 'status' => 'completed', 'closed_at' => now()->subYears(5)]);
        $open = ServiceRequest::query()->forceCreate(['user_id' => $user->id, 'service' => 'digitisation', 'details' => 'Open.', 'status' => 'sent', 'created_at' => now()->subYears(7)]);

        $this->artisan('privacy:prune-records')->assertSuccessful();

        $this->assertNull($old->fresh());
        $this->assertNotNull($recent->fresh());
        $this->assertNotNull($open->fresh());
    }

    public function test_closed_accounts_lose_payments_after_6_years_but_keep_the_register_entry(): void
    {
        $closed = User::factory()->create(['closed_at' => now()]);
        $membership = Membership::query()->create(['user_id' => $closed->id, 'grade' => Grade::Member, 'joined_on' => '2018-01-10', 'number' => 'OASIS/MEM/2018/0001', 'activated_at' => now()->subYears(8), 'lapsed_at' => now(), 'left_at' => now()]);
        $old = Charge::query()->forceCreate(['user_id' => $closed->id, 'kind' => 'induction', 'amount' => 20000, 'created_at' => now()->subYears(8)]);
        $old->payments()->create(['user_id' => $closed->id, 'receipt_number' => 'R1', 'amount' => 20000, 'method' => PaymentMethod::Cash, 'paid_on' => now()->subYears(8)->toDateString()]);
        $recent = Charge::query()->forceCreate(['user_id' => $closed->id, 'kind' => 'subscription', 'amount' => 10000, 'created_at' => now()->subYears(7)]);
        $recent->payments()->create(['user_id' => $closed->id, 'receipt_number' => 'R2', 'amount' => 10000, 'method' => PaymentMethod::Cash, 'paid_on' => now()->subYears(2)->toDateString()]);

        // An open account keeps its full history.
        $open = User::factory()->create();
        $theirs = Charge::query()->forceCreate(['user_id' => $open->id, 'kind' => 'induction', 'amount' => 20000, 'created_at' => now()->subYears(8)]);

        $this->artisan('privacy:prune-records')->assertSuccessful();

        $this->assertNull($old->fresh());
        $this->assertSame(0, $old->payments()->count());
        $this->assertNotNull($recent->fresh());
        $this->assertNotNull($theirs->fresh());
        $this->assertNotNull($membership->fresh());
    }

    public function test_the_journals_check_log_goes_after_12_months(): void
    {
        MemberCheck::query()->create(['source' => 'journals', 'matched_by' => 'email', 'current' => false, 'created_at' => now()->subMonths(13)]);
        MemberCheck::query()->create(['source' => 'journals', 'matched_by' => 'email', 'current' => false, 'created_at' => now()->subMonths(11)]);

        $this->artisan('privacy:prune-records')->assertSuccessful();

        $this->assertSame(1, MemberCheck::query()->count());
    }

    public function test_upgrade_evidence_goes_6_months_after_any_decision(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $membership = Membership::query()->create(['user_id' => $user->id, 'grade' => Grade::Member, 'joined_on' => '2025-01-10', 'number' => 'OASIS/MEM/2025/0001', 'activated_at' => now()]);
        $make = function (string $status, ?string $decided, string $path, ?string $updated = null) use ($user, $membership) {
            $request = UpgradeRequest::query()->forceCreate([
                'membership_id' => $membership->id, 'user_id' => $user->id, 'current_grade' => 'member', 'requested_grade' => 'fellow',
                'reason' => 'Years of research.', 'status' => $status, 'decided_at' => $decided, 'updated_at' => $updated ?? now(),
            ]);
            Storage::disk('local')->put($path, '%PDF-1.4');
            $request->documents()->create(['path' => $path, 'original_name' => 'e.pdf', 'mime_type' => 'application/pdf', 'size' => 8]);
        };
        $make('approved', now()->subMonths(7), 'upgrades/approved.pdf');
        $make('withdrawn', null, 'upgrades/withdrawn.pdf', now()->subMonths(7));
        $make('approved', now()->subMonths(2), 'upgrades/recent.pdf');
        $make('pending', null, 'upgrades/pending.pdf', now()->subYear());

        $this->artisan('membership:prune-documents')->assertSuccessful();

        Storage::disk('local')->assertMissing('upgrades/approved.pdf');
        Storage::disk('local')->assertMissing('upgrades/withdrawn.pdf');
        Storage::disk('local')->assertExists('upgrades/recent.pdf');
        Storage::disk('local')->assertExists('upgrades/pending.pdf');
    }
}
