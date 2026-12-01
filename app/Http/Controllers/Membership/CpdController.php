<?php

namespace App\Http\Controllers\Membership;

use App\Http\Controllers\Controller;
use App\Membership\CpdRecord;
use App\Membership\LockedFeature;
use App\Models\CpdEntry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;

/**
 * My CPD (phase 3, P3-3): OASIS events attended, added automatically and
 * verified, and activities the member records themselves. For people on
 * the register; others go back to My membership.
 */
class CpdController extends Controller
{
    public function index(Request $request): Response|RedirectResponse
    {
        if ($request->user()->membership()->doesntExist()) {
            return LockedFeature::render('cpd');
        }

        $items = CpdRecord::items($request->user());

        return Inertia::render('membership/cpd', [
            'items' => $items,
            'years' => CpdRecord::byYear($items),
            'today' => today()->toDateString(),
            'statement_url' => route('membership.cpd.statement'),
            'events_url' => route('events.index'),
        ]);
    }

    /**
     * The CPD record as a statement to print or save as PDF: one year, or
     * every year, with verified activities' check codes.
     */
    public function statement(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        $membership = $user->membership()->first();
        if ($membership === null) {
            return to_route('membership.cpd');
        }

        $items = CpdRecord::items($user);
        $years = CpdRecord::byYear($items);
        $year = $request->query('year') === 'all' ? null : ((int) $request->query('year') ?: (int) now()->format('Y'));
        $shown = $year === null ? $items : $items->where('year', $year)->values();

        return view('membership.cpd-statement', [
            'user' => $user,
            'membership' => $membership,
            'items' => $shown,
            'years' => $years,
            'year' => $year,
            'totals' => [
                'verified' => round((float) $shown->where('source', 'verified')->sum('hours'), 1),
                'self' => round((float) $shown->where('source', 'self')->sum('hours'), 1),
                'total' => round((float) $shown->sum('hours'), 1),
            ],
            'backUrl' => route('membership.cpd'),
            'backLabel' => 'My CPD',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_if($request->user()->membership()->doesntExist(), 403);

        $entry = new CpdEntry($this->validated($request));
        $entry->forceFill(['user_id' => $request->user()->id])->save();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Added to your CPD record.']);

        return to_route('membership.cpd');
    }

    public function update(Request $request, CpdEntry $entry): RedirectResponse
    {
        abort_unless($entry->user_id === $request->user()->id, 404);

        $entry->fill($this->validated($request))->save();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Saved.']);

        return to_route('membership.cpd');
    }

    public function destroy(Request $request, CpdEntry $entry): RedirectResponse
    {
        abort_unless($entry->user_id === $request->user()->id, 404);

        $entry->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Removed from your CPD record.']);

        return to_route('membership.cpd');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'provider' => ['nullable', 'string', 'max:150'],
            'activity_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after:1970-01-01'],
            'hours' => ['required', 'numeric', 'min:0.5', 'max:200', 'multiple_of:0.5'],
            'note' => ['nullable', 'string', 'max:1000'],
        ], [
            'title.required' => 'Say what the activity was.',
            'activity_on.required' => 'Give the date.',
            'activity_on.before_or_equal' => 'Record activities once they have taken place.',
            'hours.required' => 'Give the hours.',
            'hours.min' => 'Use at least half an hour.',
            'hours.multiple_of' => 'Use whole or half hours.',
        ]);
    }
}
