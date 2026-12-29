<?php

namespace App\Membership;

use App\Enums\Membership\Grade;
use App\Enums\Services\Service;
use App\Http\Controllers\Membership\DirectoryController;
use App\Models\FeedPost;
use App\Models\PrepMaterial;
use App\Models\User;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The locked preview of a member feature, for someone who cannot use it
 * yet: what it does, its actions switched off, and what they need first
 * (from MemberAccess, shared with every page). Never a redirect or a
 * hidden link (user's rule, 2026-12-01). The real actions keep their checks.
 */
final class LockedFeature
{
    public const FEATURES = ['directory', 'services', 'posts', 'upgrade', 'community', 'materials'];

    public static function render(string $feature): Response
    {
        return Inertia::render('membership/locked', [
            'feature' => $feature,
            'facts' => self::facts($feature),
            'journey' => self::journey(request()->user()),
        ]);
    }

    /**
     * The person's way in (Apply to Member), so the locked page can show how
     * far along they are. Empty for a lapsed member (their way back is the
     * dues, which the panel's sentence names) and for members who joined
     * before applications were online.
     *
     * @return list<array{key: string, label: string, state: string, detail: string|null}>
     */
    private static function journey(?User $user): array
    {
        if ($user === null) {
            return [];
        }

        $membership = $user->membership()->first();

        if ($membership?->lapsed_at !== null) {
            return [];
        }

        return Journey::for($user, $user->latestApplication()->first(), $membership);
    }

    /**
     * Figures and lists that show what the feature holds, never anyone's
     * own details.
     *
     * @return array<string, mixed>
     */
    private static function facts(string $feature): array
    {
        return match ($feature) {
            'directory' => ['listed' => DirectoryController::listed()->count()],
            'services' => ['services' => Service::options()],
            'posts' => ['min_words' => MemberPosts::MIN_WORDS],
            // How lively it is, never who wrote what.
            'community' => ['recent_posts' => FeedPost::query()->shown()->where('created_at', '>=', now()->subDays(30))->count()],
            'materials' => ['materials' => PrepMaterial::query()->where('published', true)->count()],
            'upgrade' => ['grades' => array_map(fn (Grade $grade) => [
                'label' => $grade->label(),
                'criteria' => $grade->criteria(),
            ], array_reverse(Grade::cases()))],
            default => [],
        };
    }
}
