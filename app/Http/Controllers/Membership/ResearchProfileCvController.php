<?php

namespace App\Http\Controllers\Membership;

use App\Http\Controllers\Controller;
use App\Membership\ResearchProfiles;
use App\Models\ResearchProfile;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The CV on a member's research profile (phase 2, P2-2b): one PDF, kept on
 * the private `local` disk, never in public/. Here the member uploads,
 * replaces, copies from their application, removes and downloads their own;
 * other current members download a shared one from the directory.
 */
class ResearchProfileCvController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $profile = $this->profile($request->user());

        $data = $request->validate([
            'cv' => ['required', 'file', 'mimes:pdf', 'max:'.ResearchProfile::MAX_CV_KILOBYTES],
        ], [
            'cv.required' => 'Choose a PDF to upload.',
            'cv.mimes' => 'Upload your CV as a PDF.',
            'cv.max' => 'Your CV must be 5 MB or smaller.',
            'cv.uploaded' => 'The file could not be uploaded. It may be larger than 5 MB.',
        ]);
        $file = $data['cv'];
        // The contents, not only the name, must be a PDF.
        $start = (string) file_get_contents($file->getRealPath(), length: 5);
        if ($start !== '%PDF-') {
            throw ValidationException::withMessages(['cv' => 'Upload your CV as a PDF.']);
        }

        $path = $file->storeAs("members/{$profile->user_id}", 'cv-'.Str::lower(Str::random(24)).'.pdf', 'local');
        $this->replace($profile, (string) $path, $file->getClientOriginalName(), (int) $file->getSize());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'CV uploaded.']);

        return back();
    }

    /**
     * A copy of the CV from the application they were admitted on; the
     * original stays with the application, which only staff see.
     */
    public function copyFromApplication(Request $request): RedirectResponse
    {
        $user = $request->user();
        $profile = $this->profile($user);
        $document = ResearchProfiles::applicationCv($user);
        if ($document === null || ! Storage::disk('local')->exists($document->path)) {
            throw ValidationException::withMessages(['cv' => 'There is no PDF CV on your application to use.']);
        }

        $path = "members/{$user->id}/cv-".Str::lower(Str::random(24)).'.pdf';
        Storage::disk('local')->copy($document->path, $path);
        $this->replace($profile, $path, $document->original_name, (int) Storage::disk('local')->size($path));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'CV added from your application.']);

        return back();
    }

    public function destroy(Request $request): RedirectResponse
    {
        $profile = $this->profile($request->user());
        if ($profile->cv_path !== null) {
            Storage::disk('local')->delete($profile->cv_path);
        }
        $profile->forceFill(['cv_path' => null, 'cv_name' => null, 'cv_size' => null, 'cv_uploaded_at' => null, 'share_cv' => false])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'CV removed.']);

        return back();
    }

    /**
     * Their own CV, as other members would get it.
     */
    public function show(Request $request): StreamedResponse
    {
        $profile = $this->profile($request->user());
        abort_if($profile->cv_path === null || ! Storage::disk('local')->exists($profile->cv_path), 404);

        return self::download($profile);
    }

    public static function download(ResearchProfile $profile): StreamedResponse
    {
        return Storage::disk('local')->download((string) $profile->cv_path, (string) $profile->cv_name, [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function profile(User $user): ResearchProfile
    {
        abort_if($user->membership()->doesntExist(), 403);

        return ResearchProfiles::for($user);
    }

    private function replace(ResearchProfile $profile, string $path, string $name, int $size): void
    {
        $old = $profile->cv_path;
        $name = Str::of(pathinfo($name, PATHINFO_FILENAME))->squish()->limit(120, '')->append('.pdf')->toString();
        $profile->forceFill([
            'cv_path' => $path,
            'cv_name' => $name === '.pdf' ? 'CV.pdf' : $name,
            'cv_size' => $size,
            'cv_uploaded_at' => now(),
        ])->save();
        if ($old !== null && $old !== $path) {
            Storage::disk('local')->delete($old);
        }
    }
}
