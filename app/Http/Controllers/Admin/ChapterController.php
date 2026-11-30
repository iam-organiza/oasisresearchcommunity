<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Membership\ApplicationStatus;
use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\MembershipApplication;
use App\Models\Region;
use App\Models\State;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ChapterController extends Controller
{
    /**
     * The six regional chapters with the state chapters in each, and how
     * many members and applicants each has. Applicants are people with an
     * application in progress (not a draft, not yet approved or declined),
     * so nobody is counted as both.
     */
    public function index(): Response
    {
        $members = Membership::query()->whereNotNull('state_id')
            ->selectRaw('state_id, count(*) as total')->groupBy('state_id')->pluck('total', 'state_id');
        $applicants = MembershipApplication::query()->whereNotNull('state_id')
            ->whereIn('status', [
                ApplicationStatus::Submitted->value,
                ApplicationStatus::Offered->value,
                ApplicationStatus::Accepted->value,
                ApplicationStatus::MoreInformation->value,
            ])
            ->selectRaw('state_id, count(*) as total')->groupBy('state_id')->pluck('total', 'state_id');

        return Inertia::render('admin/chapters/index', [
            'regions' => Region::query()
                ->orderBy('name')
                ->with('states.coordinator.user')
                ->get(['id', 'name'])
                ->map(function (Region $region) use ($members, $applicants) {
                    $states = $region->states
                        ->map(fn ($state) => [
                            'id' => $state->id,
                            'name' => $state->name,
                            'members' => (int) ($members[$state->id] ?? 0),
                            'applicants' => (int) ($applicants[$state->id] ?? 0),
                            'coordinator' => $state->coordinator ? [
                                'id' => $state->coordinator->id,
                                'name' => $state->coordinator->user->name,
                                'current' => $state->coordinator->isActive(),
                            ] : null,
                            'public_url' => route('chapters.show', $state->slug),
                        ])
                        ->sortBy([['members', 'desc'], ['applicants', 'desc'], ['name', 'asc']])
                        ->values();

                    return [
                        'id' => $region->id,
                        'name' => $region->name,
                        'members' => $states->sum('members'),
                        'applicants' => $states->sum('applicants'),
                        'states' => $states,
                    ];
                }),
            // Who can be a coordinator: current members, any chapter (staff pick).
            'candidates' => Membership::query()->with(['user', 'state'])
                ->whereNotNull('activated_at')->whereNull('lapsed_at')
                ->get()
                ->sortBy(fn (Membership $membership) => $membership->user->last_name.' '.$membership->user->first_name)
                ->map(fn (Membership $membership) => [
                    'id' => $membership->id,
                    'name' => $membership->user->name,
                    'number' => $membership->number,
                    'state_id' => $membership->state_id,
                    'chapter' => $membership->state?->name,
                ])
                ->values(),
        ]);
    }

    /**
     * Sets or clears a state chapter's coordinator (phase 3, P3-4). It must
     * be a current member.
     */
    public function coordinator(Request $request, State $state): RedirectResponse
    {
        $id = $request->validate([
            'membership_id' => ['nullable', 'integer'],
        ])['membership_id'] ?? null;

        if ($id !== null) {
            $membership = Membership::query()->with('user')->whereKey($id)->whereNotNull('activated_at')->whereNull('lapsed_at')->first();
            if ($membership === null) {
                throw ValidationException::withMessages(['membership_id' => 'Choose a current member.']);
            }
            $state->forceFill(['coordinator_id' => $membership->id])->save();
            Inertia::flash('toast', ['type' => 'success', 'message' => "{$membership->user->name} is now the {$state->name} coordinator."]);
        } else {
            $state->forceFill(['coordinator_id' => null])->save();
            Inertia::flash('toast', ['type' => 'success', 'message' => "{$state->name} has no coordinator now."]);
        }

        return back();
    }
}
