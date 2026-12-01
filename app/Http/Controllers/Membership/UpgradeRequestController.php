<?php

namespace App\Http\Controllers\Membership;

use App\Account\Fees;
use App\Account\Upgrades;
use App\Enums\Membership\Grade;
use App\Http\Controllers\Controller;
use App\Membership\CpdRecord;
use App\Membership\LockedFeature;
use App\Membership\UpgradeRequests;
use App\Models\UpgradeRequest;
use App\Models\UpgradeRequestDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * "Move up a grade" (phase 2, P2-4): the higher grades with what they ask
 * for and what moving up would cost today, the member's request with its
 * reasons and evidence, and how earlier requests went.
 */
class UpgradeRequestController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        $membership = $request->user()->membership()->first();
        if ($membership === null) {
            return LockedFeature::render('upgrade');
        }

        $user = $request->user();
        $requests = UpgradeRequest::query()->where('membership_id', $membership->id)->with('documents')->latest('id')->limit(5)->get();
        $cpd = CpdRecord::items($user);
        $year = (int) now()->format('Y');
        $years = $membership->yearsOnGrade();
        $fees = app(Fees::class);

        return Inertia::render('membership/upgrade', [
            'grade' => $membership->grade->label(),
            'grade_key' => $membership->grade->value,
            'years_on_grade' => $years,
            // Lowest first, for the ladder.
            'ladder' => collect(Grade::cases())->reverse()->values()->map(fn (Grade $grade) => ['value' => $grade->value, 'label' => $grade->label()]),
            // What the Registrar sees beside a request (PV11), so members can check themselves first.
            'record' => [
                'publications' => $user->publications()->count(),
                'cpd_hours' => round((float) $cpd->sum('hours'), 1),
                'cpd_hours_this_year' => round((float) $cpd->where('year', $year)->sum('hours'), 1),
            ],
            'fee_rules' => [
                ['label' => 'Under a year', 'rule' => "The difference in induction fees, plus {$fees->upgradePercent()}%", 'current' => $years < 1],
                ['label' => 'One year', 'rule' => "The new induction fee, less {$fees->upgradeDiscountAfterOneYear()}%", 'current' => $years === 1],
                ['label' => 'Two years', 'rule' => "The new induction fee, less {$fees->upgradeDiscountAfterTwoYears()}%", 'current' => $years === 2],
                ['label' => 'Three years or more', 'rule' => 'The full new induction fee', 'current' => $years >= 3],
            ],
            'blocked' => UpgradeRequests::blocked($membership),
            'grades' => collect(Upgrades::higherGrades($membership))->reverse()->values()->map(fn (Grade $grade) => [
                'value' => $grade->value,
                'label' => $grade->label(),
                'checklist' => $grade->checklist(),
                'price' => Upgrades::quote($membership, $grade),
            ]),
            'requests' => $requests->map(fn (UpgradeRequest $item) => [
                'id' => $item->id,
                'status' => $item->status,
                'status_label' => $item->statusLabel(),
                'requested' => $item->requested_grade->label(),
                // What moving up would cost if the waiting request is approved today.
                'fee' => $item->status === 'pending' && in_array($item->requested_grade, Upgrades::higherGrades($membership), true)
                    ? Upgrades::quote($membership, $item->requested_grade)['amount'] : null,
                'approved' => $item->approved_grade?->label(),
                'reason' => $item->reason,
                'note' => $item->decision_note,
                'sent' => $item->created_at->format('j F Y'),
                'decided' => $item->decided_at?->format('j F Y'),
                'documents' => $item->documents->map(fn (UpgradeRequestDocument $document) => [
                    'name' => $document->original_name,
                    'url' => route('membership.upgrade.documents.show', $document),
                ]),
            ]),
            'limits' => ['documents' => UpgradeRequest::MAX_DOCUMENTS, 'megabytes' => (int) (UpgradeRequest::MAX_KILOBYTES / 1024)],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $membership = $request->user()->membership()->firstOrFail();
        $data = $request->validate([
            'grade' => ['required', Rule::enum(Grade::class)],
            'reason' => ['required', 'string', 'min:30', 'max:2000'],
            'files' => ['array', 'max:'.UpgradeRequest::MAX_DOCUMENTS],
            'files.*' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:'.UpgradeRequest::MAX_KILOBYTES],
        ], [
            'grade.required' => 'Choose the grade you are asking for.',
            'reason.required' => 'Tell the Registrar why you now meet that grade.',
            'reason.min' => 'Say a little more: what has changed since you joined, such as a degree or new publications.',
            'files.max' => 'Send up to '.UpgradeRequest::MAX_DOCUMENTS.' files.',
            'files.*.mimes' => 'Send PDF, JPG or PNG files.',
            'files.*.max' => 'Each file must be 5 MB or smaller.',
            'files.*.uploaded' => 'A file could not be uploaded. It may be larger than 5 MB.',
        ]);

        UpgradeRequests::submit($membership, Grade::from($data['grade']), trim($data['reason']), array_values($data['files'] ?? []));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Request sent to the Registrar.']);

        return back();
    }

    public function destroy(Request $request, UpgradeRequest $upgradeRequest): RedirectResponse
    {
        abort_unless($upgradeRequest->user_id === $request->user()->id, 404);
        UpgradeRequests::withdraw($upgradeRequest);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Request withdrawn.']);

        return back();
    }

    /**
     * A file sent with a request: its member, or staff who manage members.
     */
    public function document(Request $request, UpgradeRequestDocument $document): StreamedResponse
    {
        $owner = $document->request->user_id === $request->user()->id;
        abort_unless($owner || Gate::allows('manage-members'), 404);
        abort_unless(Storage::disk('local')->exists($document->path), 404);

        return Storage::disk('local')->download($document->path, $document->original_name, [
            'Content-Type' => $document->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
