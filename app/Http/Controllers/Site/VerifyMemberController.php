<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Membership\MemberLookup;
use App\Models\Membership;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * "Verify a member", for employers, clients and anyone shown a certificate
 * (OASIS, 2026-11-29). The certificate's QR opens /verify/{code} and shows the
 * full result. Typing a membership number also needs the member's surname:
 * numbers run in order, so the number alone would let anyone read the
 * register one number at a time.
 */
class VerifyMemberController extends Controller
{
    public function form(): View
    {
        return view('site.verify', ['membership' => null]);
    }

    public function lookup(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'number' => ['required', 'string', 'max:40'],
            'surname' => ['required', 'string', 'max:100'],
        ], [
            'number.required' => 'Enter the membership number, as on the certificate.',
            'surname.required' => "Enter the member's surname.",
        ]);

        $membership = MemberLookup::byNumberAndSurname($data['number'], $data['surname']);

        // One answer for a wrong number and a wrong surname, so neither can be found out on its own.
        if (! $membership) {
            return back()->withInput()->withErrors([
                'number' => 'No member matches that number and surname. Check both against the certificate.',
            ]);
        }

        return to_route('verify.show', $membership->verify_code);
    }

    public function show(string $code): View
    {
        $membership = Membership::query()->with('user')->whereNotNull('number')->where('verify_code', $code)->first();

        abort_if($membership === null, 404);

        return view('site.verify', ['membership' => $membership]);
    }
}
