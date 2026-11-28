<?php

namespace App\Http\Controllers\Admin\Website;

use App\Content\Changes;
use App\Content\SiteContentStore;
use App\Http\Controllers\Controller;
use App\Models\SiteContentRevision;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Every change to the public site's sections: who, when, what changed, and
 * a way to put any version (or the original text) back.
 */
class HistoryController extends Controller
{
    /** The filter names, one per editing page. */
    private const AREAS = [
        'home' => 'Home page',
        'knowledge-base' => 'Knowledge Base page',
        'contact' => 'Contact & social',
        'legal' => 'Legal pages',
    ];

    public function __construct(private SiteContentStore $store) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $sections = $this->store->editableBy($user);
        $current = collect($sections)->map(fn ($section, $key) => $this->store->get($key));

        // The areas this person can filter by: one per editing page.
        $areas = collect($sections)
            ->groupBy(fn ($section) => $section->page(), preserveKeys: true)
            ->map(fn ($group, string $page) => ['key' => $page, 'label' => self::AREAS[$page] ?? $page])
            ->values();
        $area = $areas->firstWhere('key', $request->string('area')->value())['key'] ?? null;
        $shown = array_filter($sections, fn ($section) => $area === null || $section->page() === $area);

        // The newest revision of each section: only that one can be what the site shows now.
        $newest = SiteContentRevision::query()
            ->whereIn('key', array_keys($sections))
            ->selectRaw('`key`, max(id) as id')
            ->groupBy('key')
            ->pluck('id', 'key');

        $revisions = SiteContentRevision::query()
            ->with('user:id,first_name,last_name')
            ->whereIn('key', array_keys($shown))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        // What each revision changed, against the one before it (or the original text).
        $entries = $revisions->getCollection()->map(function (SiteContentRevision $revision) use ($sections, $current, $newest): array {
            $section = $sections[$revision->key];
            $previous = SiteContentRevision::query()
                ->where('key', $revision->key)
                ->where('id', '<', $revision->id)
                ->latest('id')
                ->first();
            $before = $previous ? $section->fromStorage($previous->value) : $section->defaults();
            $after = $section->fromStorage($revision->value);
            $at = $revision->created_at;

            return [
                'id' => $revision->id,
                'section' => $section->label(),
                'section_key' => $revision->key,
                'page' => $section->page(),
                'action' => $revision->action,
                'by' => $revision->user->name ?? 'Someone no longer on the staff',
                'day' => match (true) {
                    $at === null => '',
                    $at->isToday() => 'Today',
                    $at->isYesterday() => 'Yesterday',
                    default => $at->format('j F Y'),
                },
                'time' => $at?->format('g:i a'),
                'when' => $at?->format('j M Y, g:i a'),
                'changes' => Changes::between($section, $before, $after),
                // Live: the newest version of its section, and what the site shows.
                'is_current' => ($newest[$revision->key] ?? null) === $revision->id && $after == $current[$revision->key],
            ];
        });

        return Inertia::render('admin/website/history', [
            'entries' => $revisions->setCollection($entries),
            'areas' => $areas,
            'area' => $area,
            'sections' => collect($shown)->map(fn ($section, $key) => [
                'key' => $key,
                'label' => $section->label(),
                'is_original' => $current[$key] == $section->defaults(),
            ])->values(),
        ]);
    }

    public function restore(Request $request, SiteContentRevision $revision): RedirectResponse
    {
        $section = $this->editable($request, $revision->key);

        $this->store->restore($revision->key, $revision, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$section} is back to the version from {$revision->created_at?->format('j M Y, g:i a')}."]);

        return back();
    }

    public function restoreOriginal(Request $request, string $section): RedirectResponse
    {
        $label = $this->editable($request, $section);

        $this->store->restore($section, null, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$label} is back to the original text."]);

        return back();
    }

    private function editable(Request $request, string $key): string
    {
        /** @var User $user */
        $user = $request->user();
        $section = $this->store->editableBy($user)[$key] ?? abort(403);

        return $section->label();
    }
}
