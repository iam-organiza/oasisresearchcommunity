<?php

namespace App\Membership;

use App\Enums\Membership\ApplicationStatus;
use App\Enums\UserRole;
use App\Models\User;

/**
 * What someone still needs before they can use the members' features, and
 * the one link that gets them there. Member pages are never hidden from
 * people who are not current members yet: they open as a locked preview
 * with this sentence and link at the top (user's rule, 2026-12-01). The
 * actions behind them keep their own checks.
 */
final class MemberAccess
{
    /**
     * Who gets into the members' areas (the community feed, the member
     * directory, writing for the Knowledge Base, services): current members,
     * and admins without a membership (user's decision, 2026-12-09). Member
     * prices, the register and membership checks still go by membership
     * alone (EventRegistrations::isCurrentMember).
     */
    public static function opensMemberAreas(User $user): bool
    {
        return $user->role === UserRole::Admin || EventRegistrations::isCurrentMember($user);
    }

    /**
     * @return array{current: bool, has_record: bool, has_number: bool, need: string|null, action: array{label: string, url: string}|null}
     */
    public static function for(User $user): array
    {
        $membership = $user->membership()->first();
        $current = $membership !== null && $membership->activated_at !== null && $membership->lapsed_at === null;

        $access = [
            'current' => $current,
            'has_record' => $membership !== null,
            'has_number' => $membership?->number !== null,
            'need' => null,
            'action' => null,
        ];

        if ($current) {
            return $access;
        }

        [$need, $label, $route] = self::nextStep($user);

        return [...$access, 'need' => $need, 'action' => ['label' => $label, 'url' => route($route)]];
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private static function nextStep(User $user): array
    {
        $membership = $user->membership()->first();

        if ($membership !== null && $membership->lapsed_at !== null) {
            return ['Your membership has lapsed. Pay your dues to use it again.', 'Pay your dues', 'membership.account'];
        }

        $application = $user->latestApplication()->first();

        if ($membership === null && $application === null) {
            return ['This is for OASIS members. Apply to join; it takes about 15 minutes.', 'Apply for membership', 'membership.show'];
        }

        $journey = Journey::for($user, $application, $membership);
        $step = collect($journey)->firstWhere('state', 'current')['key'] ?? null;
        $status = $application?->status;

        return match (true) {
            $status === ApplicationStatus::Declined => ['This is for OASIS members. Your application was not admitted this time.', 'See your application', 'membership.show'],
            $step === 'apply' && $status === ApplicationStatus::MoreInformation => ['This is for OASIS members. The Registrar asked for more on your application.', 'Update your application', 'membership.show'],
            $step === 'apply' => ['This is for OASIS members. Finish and submit your application to join.', 'Continue your application', 'membership.show'],
            $step === 'offer' && $status === ApplicationStatus::Submitted => ['This is for OASIS members. Your application is with the Registrar.', 'See where it stands', 'membership.show'],
            $step === 'offer' => ['This is for OASIS members. Answer your grade offer to carry on.', 'See your offer', 'membership.show'],
            $step === 'exam_fee' => ['This is for OASIS members. Pay the exam fee, then take the exam.', 'Pay the exam fee', 'membership.account'],
            $step === 'exam' => ['This is for OASIS members. Pass the membership exam to carry on.', 'Go to the exam', 'membership.show'],
            // The membership record exists but is not active yet.
            default => ['This opens once your induction fee is paid and your membership starts.', 'Pay the induction fee', 'membership.account'],
        };
    }
}
