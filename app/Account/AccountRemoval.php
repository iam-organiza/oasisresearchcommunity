<?php

namespace App\Account;

use App\Enums\Services\RequestStatus;
use App\Models\Charge;
use App\Models\Membership;
use App\Models\Payment;
use App\Models\ServiceRequest;
use App\Models\State;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Deleting an account from the settings page (privacy policy answers,
 * 2026-12-08). Someone with nothing OASIS must keep is deleted outright.
 * Someone on the register, or with payments or service requests, has the
 * account closed instead: their name stays with the register entry, the
 * fees and payments and the service requests (kept for 6 years, see
 * PruneRecords), and everything else of theirs is deleted, as a deletion
 * would. They can no longer sign in and are never emailed again.
 */
final class AccountRemoval
{
    /**
     * @return 'deleted'|'closed'
     */
    public static function remove(User $user): string
    {
        if (! self::hasRecordsToKeep($user)) {
            $user->delete();

            return 'deleted';
        }

        self::close($user);

        return 'closed';
    }

    /**
     * What deleting this person's account would do to their own records, for
     * the settings page's dialog: deleted outright or closed, what goes (with
     * counts) and what OASIS keeps. Keys, not sentences: the page words them.
     *
     * @return array{closes: bool, number: string|null, deleted: array<string, int>, published_articles: int, kept: array<string, int>}
     */
    public static function preview(User $user): array
    {
        $id = $user->id;
        $count = fn (string $table, string $column = 'user_id'): int => DB::table($table)->where($column, $id)->count();
        $closes = self::hasRecordsToKeep($user);

        $deleted = array_filter([
            'research_profile' => $count('research_profiles'),
            'publications' => $count('member_publications'),
            'applications' => $count('membership_applications'),
            'upgrade_requests' => $count('upgrade_requests'),
            'event_places' => $count('event_registrations'),
            'cpd_entries' => $count('cpd_entries'),
            'feed_posts' => $count('feed_posts'),
            'feed_comments' => $count('feed_comments'),
            'knowledge_base_sends' => $count('member_posts'),
            'unpaid_fees' => Charge::query()->where('user_id', $id)->whereNull('cancelled_at')->whereDoesntHave('payments')->count(),
            'open_service_requests' => $closes ? ServiceRequest::query()->where('user_id', $id)->whereNull('closed_at')->count() : 0,
        ]);

        $kept = $closes ? array_filter([
            'payments' => Payment::query()->where('user_id', $id)->count(),
            'service_requests' => ServiceRequest::query()->where('user_id', $id)->count(),
        ]) : [];

        return [
            'closes' => $closes,
            'number' => $closes ? Membership::query()->where('user_id', $id)->value('number') : null,
            'deleted' => $deleted,
            // Published articles belong to the Knowledge Base and keep their byline.
            'published_articles' => DB::table('member_posts')->where('user_id', $id)->whereNotNull('post_id')->count(),
            'kept' => $kept,
        ];
    }

    public static function hasRecordsToKeep(User $user): bool
    {
        return Membership::query()->where('user_id', $user->id)->whereNotNull('number')->exists()
            || Payment::query()->where('user_id', $user->id)->exists()
            || ServiceRequest::query()->where('user_id', $user->id)->exists();
    }

    private static function close(User $user): void
    {
        // Files first, through their models, so they leave the disk.
        $user->deletePrivateFiles();

        DB::transaction(function () use ($user): void {
            $id = $user->id;

            // What a deletion would have taken. Child rows (application documents and events,
            // exam answers, upgrade evidence rows) go with their parents by cascade.
            foreach (['profiles', 'research_profiles', 'member_publications', 'membership_applications', 'exam_attempts',
                'upgrade_requests', 'event_registrations', 'cpd_entries', 'member_posts',
                'feed_reports', 'feed_likes', 'feed_comments', 'feed_posts'] as $table) {
                DB::table($table)->where('user_id', $id)->delete();
            }
            DB::table('opportunities')->where('suggested_by', $id)->update(['suggested_by' => null]);

            // Nothing more is owed: unpaid charges are cancelled; part-paid ones stay as they are.
            Charge::query()->where('user_id', $id)->whereNull('cancelled_at')->whereDoesntHave('payments')
                ->update(['cancelled_at' => now(), 'cancel_reason' => 'Account closed.']);

            ServiceRequest::query()->where('user_id', $id)->whereNull('closed_at')
                ->update(['status' => RequestStatus::Withdrawn->value, 'closed_at' => now()]);

            $membership = Membership::query()->where('user_id', $id)->first();
            if ($membership) {
                State::query()->where('coordinator_id', $membership->id)->update(['coordinator_id' => null]);
                $membership->forceFill([
                    'lapsed_at' => $membership->lapsed_at ?? now(),
                    'left_at' => now(),
                    'delivery_address' => null,
                    'delivery_city' => null,
                    'delivery_state_id' => null,
                    'delivery_phone' => null,
                ])->save();
            }

            // Only the name stays. The address can never be signed in with or written to.
            $user->forceFill([
                'email' => "closed-{$id}@closed.invalid",
                'password' => Hash::make(Str::random(64)),
                'remember_token' => null,
                'role' => 'member',
                'newsletter_opted_out_at' => $user->newsletter_opted_out_at ?? now(),
                'closed_at' => now(),
            ])->save();

            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))->where('user_id', $id)->delete();
            }
        });
    }
}
