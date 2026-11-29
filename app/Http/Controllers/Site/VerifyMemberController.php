<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Membership;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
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

        $membership = Membership::query()
            ->with('user')
            ->whereNotNull('number')
            ->where('number', self::number($data['number']))
            ->first();

        // One answer for a wrong number and a wrong surname, so neither can be found out on its own.
        if (! $membership || self::name($membership->user->last_name) !== self::name($data['surname'])) {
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

    /** "grd/2026/12" or "OASIS/GRD/2026/0012" both become OASIS/GRD/2026/0012. */
    private static function number(string $typed): string
    {
        $number = Str::upper((string) preg_replace('/\s+/', '', $typed));
        $number = Str::start($number, 'OASIS/');

        return (string) preg_replace_callback('#/(\d{1,3})$#', fn (array $m) => '/'.str_pad($m[1], 4, '0', STR_PAD_LEFT), $number);
    }

    /** Surnames compared without case, accents, spaces or hyphens: "Adé-Bayo" matches "adebayo". */
    private static function name(?string $name): string
    {
        return Str::lower((string) preg_replace('/[^a-z]/i', '', Str::ascii((string) $name)));
    }
}
