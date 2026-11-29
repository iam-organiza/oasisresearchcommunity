<?php

namespace App\Membership;

use App\Models\ApplicationPublication;
use App\Models\Membership;
use App\Models\MembershipApplication;
use App\Models\ResearchProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Members' research profiles (phase 2, P2-2). A new member's profile starts
 * from the application they were admitted on: institution, department,
 * role, publications, and the directory consent they gave (name, grade and
 * chapter only). Members added straight to the register start empty.
 */
final class ResearchProfiles
{
    /**
     * Their profile, made from their application the first time.
     */
    public static function for(User $user): ResearchProfile
    {
        return $user->researchProfile()->first() ?? self::seed($user);
    }

    public static function seed(User $user, ?Membership $membership = null): ResearchProfile
    {
        $membership ??= $user->membership()->first();
        $application = $membership?->membership_application_id
            ? MembershipApplication::query()->with('publications')->find($membership->membership_application_id)
            : null;

        return DB::transaction(function () use ($user, $application): ResearchProfile {
            /** @var ResearchProfile|null $existing */
            $existing = $user->researchProfile()->lockForUpdate()->first();
            if ($existing !== null) {
                return $existing;
            }

            $profile = $user->researchProfile()->create([
                'institution' => $application?->institution,
                'department' => $application?->department,
                'position' => $application?->current_role,
                'listed' => (bool) $application?->directory_consent,
            ]);
            $application?->publications->each(fn (ApplicationPublication $publication, int $index) => $user->publications()->create([
                'title' => $publication->title,
                'venue' => $publication->venue,
                'year' => $publication->year,
                'link' => $publication->link,
                'position' => $index,
            ]));

            return $profile;
        });
    }

    /**
     * An ORCID iD as 0000-0000-0000-000X, from the iD or its orcid.org
     * address, or null when it is not a valid one (ISO 7064 11-2 check).
     */
    public static function orcid(string $value): ?string
    {
        $digits = Str::upper((string) preg_replace('/[^0-9Xx]/', '', (string) preg_replace('#^\s*(https?://)?(www\.)?orcid\.org/#i', '', $value)));
        if (preg_match('/^\d{15}[\dX]$/', $digits) !== 1) {
            return null;
        }

        $total = 0;
        foreach (str_split(substr($digits, 0, 15)) as $digit) {
            $total = ($total + (int) $digit) * 2;
        }
        $check = (12 - $total % 11) % 11;
        if ($digits[15] !== ($check === 10 ? 'X' : (string) $check)) {
            return null;
        }

        return implode('-', str_split($digits, 4));
    }

    /**
     * Research areas from what they typed: split on commas or new lines,
     * trimmed, empty and repeated ones dropped (ignoring case).
     *
     * @return list<string>
     */
    public static function areas(string $value): array
    {
        $areas = collect(preg_split('/[,\n;]+/', $value) ?: [])
            ->map(fn (string $area) => trim((string) preg_replace('/\s+/', ' ', $area)))
            ->filter(fn (string $area) => $area !== '')
            ->unique(fn (string $area) => Str::lower($area))
            ->values()
            ->all();

        return array_values($areas);
    }
}
