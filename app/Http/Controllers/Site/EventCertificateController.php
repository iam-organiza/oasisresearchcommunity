<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\EventRegistration;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * The public check for an attendance certificate (phase 3, P3-3), opened
 * from its QR code: who attended what, and when. Shows only what is
 * printed on the certificate.
 */
class EventCertificateController extends Controller
{
    /**
     * A box to type the code from a paper certificate. A code sent with it
     * goes straight to its check; spaces, dashes and case do not matter.
     */
    public function form(Request $request): View|RedirectResponse
    {
        $typed = $request->query('code');
        if ($typed === null) {
            return view('site.event-certificate-check', ['registration' => null, 'code' => null, 'form' => true]);
        }

        $code = strtoupper((string) preg_replace('/[\s\-]+/', '', (string) $typed));
        if (preg_match('/^[A-Z0-9]{10}$/', $code) !== 1) {
            return redirect()->route('events.certificates.form')
                ->withErrors(['code' => 'A check code is 10 letters and numbers, as printed beside "Certificate" on the paper.'])
                ->withInput(['code' => (string) $typed]);
        }

        return redirect()->route('events.certificates.check', $code);
    }

    public function check(string $code): Response
    {
        $code = strtoupper($code);
        $registration = EventRegistration::query()
            ->with(['event', 'user'])
            ->where('certificate_code', $code)
            ->whereNotNull('attended_at')
            ->first();

        // No certificate with this code: the page explains, and tools see "not found".
        return response()->view('site.event-certificate-check', ['registration' => $registration, 'code' => $code, 'form' => false], $registration ? 200 : 404);
    }
}
