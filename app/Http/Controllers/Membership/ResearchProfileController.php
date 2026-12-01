<?php

namespace App\Http\Controllers\Membership;

use App\Http\Controllers\Controller;
use App\Membership\ApplicationSteps;
use App\Membership\ResearchProfiles;
use App\Models\MemberPublication;
use App\Models\ResearchProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A member's research profile (phase 2, P2-2): where they work, what they
 * research, their ORCID, a short bio and publications, and what the member
 * directory shows of them. Open to anyone signed in since 2026-12-01; it
 * shows in the directory only once they are a current member and listed.
 */
class ResearchProfileController extends Controller
{
    public function edit(Request $request): Response
    {
        $user = $request->user();
        // Open to anyone signed in (2026-12-01): it only shows in the directory once they are a
        // current member and choose to be listed, so filling it in early harms no one.
        $membership = $user->membership()->first();
        $profile = ResearchProfiles::for($user);

        return Inertia::render('membership/profile', [
            'profile' => [
                'institution' => $profile->institution ?? '',
                'department' => $profile->department ?? '',
                'position' => $profile->position ?? '',
                'areas' => implode(', ', $profile->areas ?? []),
                'orcid' => $profile->orcid ?? '',
                'bio' => $profile->bio ?? '',
                'links' => collect(ResearchProfile::LINKS)->mapWithKeys(fn (array $link, string $key) => [$key => $profile->links[$key] ?? ''])->all(),
                'listed' => $profile->listed,
                'show_details' => $profile->show_details,
                'share_cv' => $profile->share_cv,
                'publications' => $user->publications()->get()->map(fn (MemberPublication $publication) => [
                    'title' => $publication->title,
                    'venue' => $publication->venue,
                    'year' => (string) $publication->year,
                    'link' => $publication->link ?? '',
                ])->values(),
            ],
            // Their CV, kept apart from the form (uploading and removing save at once).
            'cv' => $profile->cv_path ? [
                'name' => $profile->cv_name,
                'size' => $profile->cv_size,
                'uploaded' => $profile->cv_uploaded_at?->format('j F Y'),
                'url' => route('membership.profile.cv'),
            ] : null,
            'application_cv' => $profile->cv_path === null && ResearchProfiles::applicationCv($user) !== null,
            // A CV is kept on the profile until removed, so only people on the register add one.
            'can_add_cv' => $membership !== null,
            'is_current' => $membership !== null && $membership->isActive(),
            'link_labels' => collect(ResearchProfile::LINKS)->map(fn (array $link) => $link['label'])->all(),
            'member' => [
                'name' => $user->name,
                'grade' => $membership?->grade->label(),
                'chapter' => $membership?->state?->name,
            ],
            'limits' => [
                'areas' => ResearchProfile::MAX_AREAS,
                'bio' => ResearchProfile::MAX_BIO,
                'publications' => ApplicationSteps::MAX_PUBLICATIONS,
                'cv_megabytes' => (int) (ResearchProfile::MAX_CV_KILOBYTES / 1024),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'institution' => ['required', 'string', 'max:150'],
            'department' => ['nullable', 'string', 'max:150'],
            'position' => ['required', 'string', 'max:150'],
            'areas' => ['nullable', 'string', 'max:600'],
            'orcid' => ['nullable', 'string', 'max:60'],
            'bio' => ['nullable', 'string', 'max:'.ResearchProfile::MAX_BIO],
            'links' => ['array'],
            'links.*' => ['nullable', 'string', 'max:300'],
            'listed' => ['boolean'],
            'show_details' => ['boolean'],
            'share_cv' => ['boolean'],
            'publications' => ['array', 'max:'.ApplicationSteps::MAX_PUBLICATIONS],
            'publications.*.title' => ['required', 'string', 'max:300'],
            'publications.*.venue' => ['required', 'string', 'max:200'],
            'publications.*.year' => ['required', 'integer', 'min:1950', 'max:'.now()->year],
            'publications.*.link' => ['nullable', 'url:http,https', 'max:500'],
        ], [
            'institution.required' => 'Enter your institution or organisation.',
            'position.required' => 'Enter your current role or rank.',
            'bio.max' => 'Keep your bio to '.ResearchProfile::MAX_BIO.' characters.',
            'publications.*.title.required' => 'Give the title of each publication.',
            'publications.*.venue.required' => 'Give the journal, publisher or book for each publication.',
            'publications.*.year.required' => 'Give the year of each publication.',
            'publications.*.year.*' => 'Give the year as four digits, no later than this year.',
            'publications.*.link.url' => 'Links must be full web addresses, starting with https://.',
        ]);

        $areas = ResearchProfiles::areas($data['areas'] ?? '');
        $orcid = trim($data['orcid'] ?? '') === '' ? null : ResearchProfiles::orcid($data['orcid']);
        $errors = [];
        if (count($areas) > ResearchProfile::MAX_AREAS) {
            $errors['areas'] = 'List up to '.ResearchProfile::MAX_AREAS.' areas.';
        } elseif (collect($areas)->contains(fn (string $area) => mb_strlen($area) > 60)) {
            $errors['areas'] = 'Keep each area to 60 characters.';
        }
        $links = [];
        foreach (ResearchProfile::LINKS as $key => $link) {
            $typed = trim((string) ($data['links'][$key] ?? ''));
            if ($typed === '') {
                continue;
            }
            $address = ResearchProfiles::link($key, $typed);
            if ($address === null) {
                $errors["links.{$key}"] = $link['hosts'] === null
                    ? 'Enter a full web address, such as https://example.org.'
                    : 'Enter the address of your '.$link['label'].' page.';
            } else {
                $links[$key] = $address;
            }
        }
        if (trim($data['orcid'] ?? '') !== '' && $orcid === null) {
            $errors['orcid'] = 'That is not a valid ORCID iD. It looks like 0000-0002-1825-0097.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($user, $data, $areas, $orcid, $links): void {
            $profile = ResearchProfiles::for($user);
            $listed = (bool) ($data['listed'] ?? false);
            $details = $listed && (bool) ($data['show_details'] ?? false);
            $profile->update([
                'institution' => trim($data['institution']),
                'department' => trim($data['department'] ?? '') ?: null,
                'position' => trim($data['position']),
                'areas' => $areas ?: null,
                'orcid' => $orcid,
                'links' => $links ?: null,
                'bio' => trim($data['bio'] ?? '') ?: null,
                'listed' => $listed,
                // Details only show inside a listing, and the CV only with the details.
                'show_details' => $details,
                'share_cv' => $details && $profile->cv_path !== null && (bool) ($data['share_cv'] ?? false),
            ]);

            $user->publications()->delete();
            foreach (array_values($data['publications'] ?? []) as $index => $publication) {
                $user->publications()->create([
                    'title' => trim($publication['title']),
                    'venue' => trim($publication['venue']),
                    'year' => (int) $publication['year'],
                    'link' => trim($publication['link'] ?? '') ?: null,
                    'position' => $index,
                ]);
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Profile saved.']);

        return back();
    }
}
