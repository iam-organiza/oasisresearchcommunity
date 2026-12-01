<?php

namespace App\Membership;

use App\Enums\Opportunities\OpportunityKind;
use App\Enums\Opportunities\OpportunityStatus;
use App\Enums\UserRole;
use App\Models\Opportunity;
use App\Models\User;
use App\Notifications\Opportunities\OpportunitySuggested;
use App\Notifications\Opportunities\SuggestionDeclined;
use App\Notifications\Opportunities\SuggestionPublished;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The opportunities board (phase 4, P4-1). Editors publish opportunities;
 * current members can suggest one, which waits for the editors (user's
 * decision, 2026-11-30). Suggesters hear when theirs is published or
 * declined.
 */
final class Opportunities
{
    /** Suggestions a member can have waiting at once. */
    public const MAX_WAITING = 5;

    /**
     * The fields, as staff and members fill them in. Members do not choose
     * whether it is for members only; the editors do.
     *
     * @return array<string, mixed>
     */
    public static function validate(Request $request, bool $byStaff): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'kind' => ['required', Rule::enum(OpportunityKind::class)],
            'organisation' => ['required', 'string', 'max:160'],
            'location' => ['nullable', 'string', 'max:120'],
            'summary' => ['required', 'string', 'max:300'],
            'description' => ['nullable', 'string', 'max:6000'],
            'apply_url' => ['nullable', 'url:https', 'max:500', 'required_without:apply_note'],
            'apply_note' => ['nullable', 'string', 'max:300', 'required_without:apply_url'],
            'closes_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'members_only' => $byStaff ? ['boolean'] : ['prohibited'],
        ], [
            'title.required' => 'Give it a title.',
            'organisation.required' => 'Say who is offering it.',
            'summary.required' => 'Write a sentence or two for the list.',
            'apply_url.url' => 'Use a full https:// link.',
            'apply_url.required_without' => 'Give a link to apply, or say how to apply.',
            'apply_note.required_without' => 'Give a link to apply, or say how to apply.',
            'closes_on.required' => 'Give the closing date.',
            'closes_on.after_or_equal' => 'The closing date has passed.',
        ]);
        $data['members_only'] = $byStaff && (bool) ($data['members_only'] ?? false);

        return $data;
    }

    public static function suggest(Request $request): Opportunity
    {
        $user = $request->user();
        if (! EventRegistrations::isCurrentMember($user)) {
            throw ValidationException::withMessages(['title' => 'Suggesting opportunities is open to current members.']);
        }
        $waiting = Opportunity::query()->where('suggested_by', $user->id)->where('status', OpportunityStatus::Suggested->value)->count();
        if ($waiting >= self::MAX_WAITING) {
            throw ValidationException::withMessages(['title' => 'You have '.self::MAX_WAITING.' suggestions waiting for the editors. Please wait for them to be looked at.']);
        }

        $note = $request->validate(
            ['suggestion_note' => ['nullable', 'string', 'max:1000']],
            ['suggestion_note.max' => 'Keep the note to 1,000 characters.'],
        )['suggestion_note'] ?? null;
        $data = self::validate($request, byStaff: false);

        // The same call already on the board, or already with the editors.
        if (! empty($data['apply_url']) && ($same = self::sameLink((string) $data['apply_url'])) !== null) {
            throw ValidationException::withMessages(['apply_url' => $same->isPublished()
                ? 'This is already on the board as "'.$same->title.'".'
                : 'The editors already have this one, as "'.$same->title.'".']);
        }

        $opportunity = new Opportunity($data);
        $opportunity->forceFill([
            'slug' => Opportunity::uniqueSlug($opportunity->title),
            'status' => OpportunityStatus::Suggested,
            'suggested_by' => $user->id,
            'suggestion_note' => filled($note) ? trim((string) $note) : null,
        ])->save();

        MembershipMail::send(self::editors(), new OpportunitySuggested($opportunity));

        return $opportunity;
    }

    /**
     * A link as compared for duplicates: no scheme, "www." or trailing slash, any case.
     */
    public static function linkKey(string $url): string
    {
        $key = mb_strtolower(trim($url));
        $key = (string) preg_replace('#^https?://(www\.)?#', '', $key);
        $key = (string) preg_replace('#[\#].*$#', '', $key);

        return rtrim($key, '/');
    }

    /**
     * An open, waiting or draft opportunity with the same link, if any.
     */
    public static function sameLink(string $url): ?Opportunity
    {
        $key = self::linkKey($url);

        return Opportunity::query()
            ->whereIn('status', [OpportunityStatus::Published->value, OpportunityStatus::Suggested->value, OpportunityStatus::Draft->value])
            ->whereNotNull('apply_url')
            ->whereDate('closes_on', '>=', today())
            ->get()
            ->first(fn (Opportunity $other) => self::linkKey((string) $other->apply_url) === $key);
    }

    public static function publish(Opportunity $opportunity): void
    {
        if (! in_array($opportunity->status, [OpportunityStatus::Draft, OpportunityStatus::Suggested], true)) {
            throw ValidationException::withMessages(['status' => 'Only a draft or a suggestion can be published.']);
        }
        if ($opportunity->isClosed()) {
            throw ValidationException::withMessages(['status' => 'Its closing date has passed. Change the date to publish it.']);
        }

        $wasSuggestion = $opportunity->status === OpportunityStatus::Suggested;
        $opportunity->forceFill(['status' => OpportunityStatus::Published, 'published_at' => now()])->save();

        if ($wasSuggestion && $opportunity->suggester !== null) {
            MembershipMail::send($opportunity->suggester, new SuggestionPublished($opportunity));
        }
    }

    public static function decline(Opportunity $opportunity, string $reason): void
    {
        if ($opportunity->status !== OpportunityStatus::Suggested) {
            throw ValidationException::withMessages(['decline_reason' => 'Only a suggestion can be declined.']);
        }

        $opportunity->forceFill(['status' => OpportunityStatus::Declined, 'decline_reason' => $reason])->save();
        if ($opportunity->suggester !== null) {
            MembershipMail::send($opportunity->suggester, new SuggestionDeclined($opportunity));
        }
    }

    /**
     * Who hears about new suggestions: the editors, or the admins if there
     * is no editor yet.
     *
     * @return Collection<int, User>
     */
    public static function editors(): Collection
    {
        $editors = User::query()->where('role', UserRole::Editor->value)->get();

        return $editors->isNotEmpty() ? $editors : User::query()->where('role', UserRole::Admin->value)->get();
    }
}
