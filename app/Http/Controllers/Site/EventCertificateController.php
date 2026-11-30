<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\EventRegistration;
use Illuminate\View\View;

/**
 * The public check for an attendance certificate (phase 3, P3-3), opened
 * from its QR code: who attended what, and when. Shows only what is
 * printed on the certificate.
 */
class EventCertificateController extends Controller
{
    public function check(string $code): View
    {
        $registration = EventRegistration::query()
            ->with(['event', 'user'])
            ->where('certificate_code', strtoupper($code))
            ->whereNotNull('attended_at')
            ->first();

        return view('site.event-certificate-check', ['registration' => $registration, 'code' => strtoupper($code)]);
    }
}
