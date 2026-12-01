<?php

namespace App\Http\Controllers\Admin;

use App\Account\Upgrades;
use App\Enums\Membership\Grade;
use App\Http\Controllers\Controller;
use App\Membership\CpdRecord;
use App\Membership\UpgradeRequests;
use App\Models\MemberPublication;
use App\Models\UpgradeRequest;
use App\Models\UpgradeRequestDocument;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Upgrade requests for the Registrar (phase 2, P2-4): the waiting ones
 * first, then those already dealt with. Approving offers the upgrade at the
 * usual price; declining needs a reason, which the member sees.
 */
class UpgradeRequestController extends Controller
{
    /** A waiting request is marked as overdue after this many days. */
    public const STALE_DAYS = 7;

    public function index(Request $request): Response
    {
        $show = $request->query('show') === 'done' ? 'done' : 'waiting';
        $search = Str::limit(trim((string) $request->query('search', '')), 100, '');

        $requests = UpgradeRequest::query()
            ->with(['user:id,first_name,last_name', 'decider:id,first_name,last_name', 'membership:id,number,state_id', 'membership.state:id,name', 'charge.payments'])
            ->withCount('documents')
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->whereHas('membership', fn (Builder $membership) => $membership->where('number', 'like', "%{$search}%"))
                ->orWhereHas('user', fn (Builder $user) => $user
                    ->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%"))))
            ->when($show === 'waiting', fn ($query) => $query->where('status', 'pending')->oldest('id'))
            ->when($show === 'done', fn ($query) => $query->where('status', '!=', 'pending')->latest('decided_at'))
            ->paginate(25)
            ->withQueryString()
            ->through(function (UpgradeRequest $item): array {
                $user = $item->user;
                $cpd = $item->status === 'pending' ? CpdRecord::items($user) : null;

                return [
                    'id' => $item->id,
                    'name' => $user->name,
                    'number' => $item->membership->number,
                    'chapter' => $item->membership->state?->name,
                    'from' => $item->current_grade->label(),
                    'to' => $item->requested_grade->label(),
                    // Asking for more than the next grade up.
                    'skips' => self::skips($item),
                    'status' => $item->status,
                    'status_label' => $item->statusLabel(),
                    'approved' => $item->approved_grade?->label(),
                    'sent' => $item->created_at->format('j M Y'),
                    'days' => self::daysWaiting($item),
                    'decided' => $item->decided_at?->format('j M Y'),
                    'decider' => $item->decider?->name,
                    'fee' => $item->charge ? ['amount' => $item->charge->amount, 'status' => $item->charge->status()] : null,
                    // What the request brings, for waiting ones.
                    'files' => $item->documents_count,
                    'publications' => $item->status === 'pending' ? $user->publications()->count() : null,
                    'cpd_hours' => $cpd ? round((float) $cpd->sum('hours'), 1) : null,
                    'url' => route('admin.upgrade-requests.show', $item),
                ];
            });

        return Inertia::render('admin/upgrade-requests/index', [
            'requests' => $requests,
            'show' => $show,
            'search' => $search,
            'stale_after' => self::STALE_DAYS,
            'counts' => [
                'waiting' => UpgradeRequest::query()->where('status', 'pending')->count(),
                'done' => UpgradeRequest::query()->where('status', '!=', 'pending')->count(),
            ],
        ]);
    }

    public function show(UpgradeRequest $upgradeRequest): Response
    {
        $upgradeRequest->load(['user.researchProfile', 'membership.state', 'documents', 'decider', 'charge']);
        $membership = $upgradeRequest->membership;
        $profile = $upgradeRequest->user->researchProfile;

        return Inertia::render('admin/upgrade-requests/show', [
            'request' => [
                'id' => $upgradeRequest->id,
                'status' => $upgradeRequest->status,
                'status_label' => $upgradeRequest->statusLabel(),
                'name' => $upgradeRequest->user->name,
                'number' => $membership->number,
                'chapter' => $membership->state?->name,
                'grade_now' => $membership->grade->label(),
                'grade_then' => $upgradeRequest->current_grade->label(),
                'years_on_grade' => $membership->yearsOnGrade(),
                'joined' => $membership->joined_on->format('j F Y'),
                'days' => self::daysWaiting($upgradeRequest),
                'skips' => self::skips($upgradeRequest),
                'stale_after' => self::STALE_DAYS,
                // The criteria of the grade asked for, to judge the evidence against.
                'criteria' => $upgradeRequest->requested_grade->checklist(),
                'requested' => $upgradeRequest->requested_grade->value,
                'requested_label' => $upgradeRequest->requested_grade->label(),
                'reason' => $upgradeRequest->reason,
                'sent' => $upgradeRequest->created_at->format('j F Y'),
                'decided' => $upgradeRequest->decided_at?->format('j F Y'),
                'decider' => $upgradeRequest->decider?->name,
                'approved' => $upgradeRequest->approved_grade?->label(),
                'note' => $upgradeRequest->decision_note,
                'charge' => $upgradeRequest->charge ? ['amount' => $upgradeRequest->charge->amount, 'status' => $upgradeRequest->charge->status()] : null,
                'documents' => $upgradeRequest->documents->map(fn (UpgradeRequestDocument $document) => [
                    'name' => $document->original_name,
                    'url' => route('membership.upgrade.documents.show', $document),
                ]),
                'account_url' => route('admin.accounts.show', $upgradeRequest->user_id),
            ],
            // What they have told members about their work, for context (all of it: staff see it regardless of the directory choices).
            'profile' => $profile ? [
                'position' => $profile->position,
                'institution' => $profile->institution,
                'department' => $profile->department,
                'areas' => $profile->areas ?? [],
                'orcid' => $profile->orcid,
                'publications' => $upgradeRequest->user->publications()->get()->map(fn (MemberPublication $publication) => [
                    'title' => $publication->title,
                    'venue' => $publication->venue,
                    'year' => $publication->year,
                    'link' => $publication->link,
                ]),
            ] : null,
            // Their CPD record, to weigh beside the request (phase 3, P3-3; no fixed minimum).
            'cpd' => (function () use ($upgradeRequest) {
                $items = CpdRecord::items($upgradeRequest->user);

                return [
                    'years' => CpdRecord::byYear($items),
                    'items' => $items->take(30)->values(),
                    'more' => max(0, $items->count() - 30),
                ];
            })(),
            // Their other requests, newest first, for context.
            'earlier' => UpgradeRequest::query()
                ->where('membership_id', $membership->id)
                ->whereKeyNot($upgradeRequest->id)
                ->latest('id')
                ->limit(5)
                ->get()
                ->map(fn (UpgradeRequest $item) => [
                    'id' => $item->id,
                    'requested' => $item->requested_grade->label(),
                    'status' => $item->status,
                    'status_label' => $item->statusLabel(),
                    'approved' => $item->approved_grade?->label(),
                    'sent' => $item->created_at->format('j M Y'),
                    'note' => $item->decision_note,
                    'url' => route('admin.upgrade-requests.show', $item),
                ]),
            // The grades it can be approved at, with today's price for each.
            'options' => $upgradeRequest->isPending() ? collect(Upgrades::higherGrades($membership))->reverse()->values()->map(fn (Grade $grade) => [
                'value' => $grade->value,
                'label' => $grade->label(),
                'price' => Upgrades::quote($membership, $grade),
            ]) : [],
        ]);
    }

    /**
     * Asking for more than the next grade up (Graduate to Fellow, say).
     */
    private static function skips(UpgradeRequest $item): bool
    {
        $order = array_map(fn (Grade $grade) => $grade->value, array_reverse(Grade::cases()));

        return (int) array_search($item->requested_grade->value, $order, true) - (int) array_search($item->current_grade->value, $order, true) > 1;
    }

    private static function daysWaiting(UpgradeRequest $item): int
    {
        return (int) $item->created_at->startOfDay()->diffInDays(now()->startOfDay(), absolute: true);
    }

    public function decide(Request $request, UpgradeRequest $upgradeRequest): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'decline'])],
            'grade' => ['required_if:decision,approve', 'nullable', Rule::enum(Grade::class)],
            'note' => ['required_if:decision,decline', 'nullable', 'string', 'max:2000'],
        ], [
            'decision.required' => 'Choose to approve or decline.',
            'grade.required_if' => 'Choose the grade to approve.',
            'note.required_if' => 'Give the reason. The member sees it.',
        ]);

        if ($data['decision'] === 'approve') {
            $charge = UpgradeRequests::approve($upgradeRequest, Grade::from($data['grade']), trim((string) ($data['note'] ?? '')) ?: null, $request->user());
            Inertia::flash('toast', ['type' => 'success', 'message' => "Approved. {$upgradeRequest->user->first_name} has been offered {$charge->label()} at ₦".number_format($charge->amount).' and emailed.']);
        } else {
            UpgradeRequests::decline($upgradeRequest, trim((string) $data['note']), $request->user());
            Inertia::flash('toast', ['type' => 'success', 'message' => "Declined. {$upgradeRequest->user->first_name} has been emailed the reason."]);
        }

        return back();
    }
}
