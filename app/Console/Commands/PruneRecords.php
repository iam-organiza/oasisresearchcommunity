<?php

namespace App\Console\Commands;

use App\Models\AccountEvent;
use App\Models\Charge;
use App\Models\MemberCheck;
use App\Models\ServiceRequest;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The keeping periods from the privacy policy answers (2026-12-08):
 * - service requests and their quotes, 6 years after they close;
 * - fees and payments of closed accounts, 6 years after the charge and its
 *   last payment (accounting records); the register entry itself stays;
 * - the OASIS Journals check log, 12 months.
 * Runs nightly from the scheduler.
 */
class PruneRecords extends Command
{
    protected $signature = 'privacy:prune-records {--dry-run : Count what would be deleted without deleting it}';

    protected $description = 'Delete service requests, closed accounts\' payments and Journals checks past their keeping period';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $sixYears = now()->subYears(6);

        $requests = ServiceRequest::query()->whereNotNull('closed_at')->where('closed_at', '<=', $sixYears);
        $this->report($dry, 'service request(s)', $dry ? $requests->count() : $requests->delete());

        $charges = Charge::query()
            ->whereHas('user', fn (Builder $user) => $user->whereNotNull('closed_at'))
            ->where('created_at', '<=', $sixYears)
            ->whereDoesntHave('payments', fn (Builder $payment) => $payment->where('paid_on', '>', $sixYears->toDateString()));
        $count = $charges->count();
        if (! $dry && $count > 0) {
            DB::transaction(function () use ($charges): void {
                $ids = $charges->pluck('id');
                AccountEvent::query()->whereIn('charge_id', $ids)->delete();
                // Payments and online payment attempts go with their charge by cascade.
                Charge::query()->whereIn('id', $ids)->delete();
            });
        }
        $this->report($dry, 'charge(s) of closed accounts, with their payments', $count);

        $checks = MemberCheck::query()->where('created_at', '<=', now()->subMonths(12));
        $this->report($dry, 'OASIS Journals check(s)', $dry ? $checks->count() : $checks->delete());

        return self::SUCCESS;
    }

    private function report(bool $dry, string $what, int $count): void
    {
        $this->info(($dry ? 'Would delete' : 'Deleted')." {$count} {$what}.");
    }
}
