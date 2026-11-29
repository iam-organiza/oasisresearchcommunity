<?php

namespace App\Http\Controllers\Membership;

use App\Http\Controllers\Controller;
use App\Membership\Qr;
use App\Models\Membership;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The member's certificate and card (OASIS, 2026-11-29): print-ready pages
 * the member prints or saves as PDF from the browser, each with a QR code
 * that opens their public check, so anyone can see today's standing. They
 * always show the current grade, and say so when the membership is not
 * current. No signatures until OASIS supplies real ones.
 */
class CertificateController extends Controller
{
    public function certificate(Request $request): View|RedirectResponse
    {
        return $this->page($request, 'membership.certificate');
    }

    public function card(Request $request): View|RedirectResponse
    {
        return $this->page($request, 'membership.card');
    }

    /**
     * @param  view-string  $view
     */
    private function page(Request $request, string $view): View|RedirectResponse
    {
        $membership = Membership::query()->with('user')->where('user_id', $request->user()->id)->whereNotNull('number')->first();

        // No number yet: nothing to certify, so back to where the next step is shown.
        if ($membership === null) {
            return to_route('membership.show');
        }

        return view($view, [
            'membership' => $membership,
            'qr' => Qr::svg($membership->verifyUrl()),
        ]);
    }
}
