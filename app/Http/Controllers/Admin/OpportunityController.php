<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Opportunities\OpportunityKind;
use App\Enums\Opportunities\OpportunityStatus;
use App\Http\Controllers\Controller;
use App\Membership\Opportunities;
use App\Models\Opportunity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Editors run the opportunities board (phase 4, P4-1): publish, take down,
 * and decide on members' suggestions.
 */
class OpportunityController extends Controller
{
    private const TABS = ['open', 'suggested', 'drafts', 'closed', 'declined'];

    public function index(Request $request): Response
    {
        $show = in_array($request->query('show'), self::TABS, true) ? (string) $request->query('show') : 'open';
        $search = Str::limit(trim((string) $request->query('search', '')), 100, '');
        $like = '%'.str_replace(['%', '_', '\\'], '', $search).'%';

        $items = $this->tab($show)
            ->with('suggester')
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('title', 'like', $like)->orWhere('organisation', 'like', $like)))
            ->orderBy('closes_on', $show === 'closed' || $show === 'declined' ? 'desc' : 'asc')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Opportunity $item) => [
                'id' => $item->id,
                'title' => $item->title,
                'kind' => $item->kind->label(),
                'organisation' => $item->organisation,
                'location' => $item->location,
                'closes' => $item->closes_on->format('j M Y'),
                // Whole days until it closes: negative once closed.
                'days' => (int) today()->diffInDays($item->closes_on, false),
                'members_only' => $item->members_only,
                'status' => $item->status->value,
                'suggested_by' => $item->suggester?->name,
                'sent' => $item->created_at->format('j M Y'),
                'sent_days' => (int) $item->created_at->startOfDay()->diffInDays(now()->startOfDay(), absolute: true),
                'decline_reason' => $item->decline_reason,
                'edit_url' => route('admin.opportunities.edit', $item),
                'public_url' => $item->status === OpportunityStatus::Published ? route('opportunities.show', $item->slug) : null,
            ]);

        return Inertia::render('admin/opportunities/index', [
            'items' => $items,
            'show' => $show,
            'search' => $search,
            'counts' => collect(self::TABS)->mapWithKeys(fn (string $tab) => [$tab => $this->tab($tab)->count()]),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/opportunities/form', ['kinds' => OpportunityKind::options(), 'opportunity' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $opportunity = new Opportunity(Opportunities::validate($request, byStaff: true));
        $opportunity->forceFill([
            'slug' => Opportunity::uniqueSlug($opportunity->title),
            'status' => OpportunityStatus::Draft,
            'created_by' => $request->user()->id,
        ])->save();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Saved as a draft. Publish it when it is ready.']);

        return to_route('admin.opportunities.edit', $opportunity);
    }

    public function edit(Opportunity $opportunity): Response
    {
        $opportunity->load('suggester');

        return Inertia::render('admin/opportunities/form', [
            'kinds' => OpportunityKind::options(),
            'opportunity' => [
                'id' => $opportunity->id,
                'title' => $opportunity->title,
                'kind' => $opportunity->kind->value,
                'organisation' => $opportunity->organisation,
                'location' => $opportunity->location ?? '',
                'summary' => $opportunity->summary,
                'description' => $opportunity->description ?? '',
                'apply_url' => $opportunity->apply_url ?? '',
                'apply_note' => $opportunity->apply_note ?? '',
                'closes_on' => $opportunity->closes_on->toDateString(),
                'members_only' => $opportunity->members_only,
                'status' => $opportunity->status->value,
                'closed' => $opportunity->isClosed(),
                'suggested_by' => $opportunity->suggester?->name,
                'suggested_on' => $opportunity->suggested_by ? $opportunity->created_at->format('j M Y') : null,
                'decline_reason' => $opportunity->decline_reason,
                'suggestion_note' => $opportunity->suggestion_note,
                'public_url' => $opportunity->isPublished() ? route('opportunities.show', $opportunity->slug) : null,
            ],
        ]);
    }

    public function update(Request $request, Opportunity $opportunity): RedirectResponse
    {
        abort_if($opportunity->status === OpportunityStatus::Declined, 403, 'A declined suggestion cannot be changed.');

        $opportunity->fill(Opportunities::validate($request, byStaff: true))->save();
        Inertia::flash('toast', ['type' => 'success', 'message' => $opportunity->isPublished() ? 'Saved. The board shows the change.' : 'Saved.']);

        return to_route('admin.opportunities.edit', $opportunity);
    }

    public function publish(Opportunity $opportunity): RedirectResponse
    {
        $wasSuggestion = $opportunity->status === OpportunityStatus::Suggested;
        Opportunities::publish($opportunity);
        Inertia::flash('toast', ['type' => 'success', 'message' => $wasSuggestion
            ? 'Published. We emailed the member who suggested it.'
            : 'Published. It is now on the Opportunities page.']);

        return to_route('admin.opportunities.edit', $opportunity);
    }

    /** Takes a published opportunity off the board, back to a draft. */
    public function unpublish(Opportunity $opportunity): RedirectResponse
    {
        abort_unless($opportunity->isPublished(), 403);
        $opportunity->forceFill(['status' => OpportunityStatus::Draft])->save();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Taken down. It is a draft again.']);

        return to_route('admin.opportunities.edit', $opportunity);
    }

    public function decline(Request $request, Opportunity $opportunity): RedirectResponse
    {
        $reason = $request->validate(
            ['decline_reason' => ['required', 'string', 'max:500']],
            ['decline_reason.required' => 'Say why. The member gets this in an email.'],
        )['decline_reason'];

        Opportunities::decline($opportunity, $reason);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Declined. We emailed the member your reason.']);

        return to_route('admin.opportunities.index', ['show' => 'suggested']);
    }

    public function destroy(Opportunity $opportunity): RedirectResponse
    {
        abort_unless(in_array($opportunity->status, [OpportunityStatus::Draft, OpportunityStatus::Declined], true), 403);
        $opportunity->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Deleted.']);

        return to_route('admin.opportunities.index', ['show' => 'drafts']);
    }

    /**
     * @return Builder<Opportunity>
     */
    private function tab(string $tab): Builder
    {
        $query = Opportunity::query();

        return match ($tab) {
            'suggested' => $query->where('status', OpportunityStatus::Suggested->value),
            'drafts' => $query->where('status', OpportunityStatus::Draft->value),
            'declined' => $query->where('status', OpportunityStatus::Declined->value),
            'closed' => $query->where('status', OpportunityStatus::Published->value)->whereDate('closes_on', '<', today()),
            default => $query->open(),
        };
    }
}
