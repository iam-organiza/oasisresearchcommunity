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
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
    public function index(Request $request): Response
    {
        $show = $request->query('show') === 'done' ? 'done' : 'waiting';

        $requests = UpgradeRequest::query()
            ->with(['user:id,first_name,last_name', 'decider:id,first_name,last_name'])
            ->when($show === 'waiting', fn ($query) => $query->where('status', 'pending')->oldest('id'))
            ->when($show === 'done', fn ($query) => $query->where('status', '!=', 'pending')->latest('decided_at'))
            ->paginate(25)
            ->withQueryString()
            ->through(fn (UpgradeRequest $item) => [
                'id' => $item->id,
                'name' => $item->user->name,
                'from' => $item->current_grade->label(),
                'to' => $item->requested_grade->label(),
                'status' => $item->status,
                'status_label' => $item->statusLabel(),
                'sent' => $item->created_at->format('j M Y'),
                'decided' => $item->decided_at?->format('j M Y'),
                'url' => route('admin.upgrade-requests.show', $item),
            ]);

        return Inertia::render('admin/upgrade-requests/index', [
            'requests' => $requests,
            'show' => $show,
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
            // The grades it can be approved at, with today's price for each.
            'options' => $upgradeRequest->isPending() ? collect(Upgrades::higherGrades($membership))->reverse()->values()->map(fn (Grade $grade) => [
                'value' => $grade->value,
                'label' => $grade->label(),
                'price' => Upgrades::quote($membership, $grade),
            ]) : [],
        ]);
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
