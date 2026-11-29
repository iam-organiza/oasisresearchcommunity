<?php

namespace App\Http\Controllers\Account;

use App\Account\AccountStatement;
use App\Account\DuesPlan;
use App\Account\ExchangeRate;
use App\Account\OnlineCheckout;
use App\Account\Paystack;
use App\Enums\Account\ChargeKind;
use App\Http\Controllers\Controller;
use App\Models\Charge;
use App\Models\Membership;
use App\Models\OnlinePayment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A member's own fees and payments, and paying them online.
 */
class AccountController extends Controller
{
    public function show(Request $request, Paystack $paystack, ExchangeRate $rates): Response
    {
        $user = $request->user();
        $membership = $user->membership;

        return Inertia::render('membership/account', [
            'statement' => AccountStatement::for($user),
            'member' => $membership ? [
                'number' => $membership->number,
                'active' => $membership->isActive(),
                'status' => $membership->statusLabel(),
            ] : null,
            'plan' => $membership?->activated_at !== null ? self::planFor($membership) : null,
            'notice' => $request->session()->get('payment_notice'),
            'online' => $paystack->enabled() ? [
                'usd' => $paystack->usdEnabled() && $rates->current() !== null,
                // The dialog works out Paystack's charge with the same figures the server uses.
                'fees' => config('services.paystack.fees'),
                'rate' => $rates->current(),
                'margin' => (int) config('membership.dollar_margin_percent'),
                'minimum_part' => OnlineCheckout::MINIMUM_PART,
            ] : null,
            // Payments started in the last day that Paystack has not confirmed yet, so nobody pays twice.
            'waiting' => OnlinePayment::query()
                ->where('user_id', $user->id)
                ->where('status', 'pending')
                ->where('created_at', '>=', now()->subDay())
                ->with('charge')
                ->latest()
                ->get()
                ->map(fn (OnlinePayment $attempt) => [
                    'reference' => $attempt->reference,
                    'charge' => $attempt->charge->label(),
                    'total' => $attempt->money($attempt->total_minor),
                    'started' => $attempt->created_at->format('j M, g:i a'),
                ]),
        ]);
    }

    /**
     * The member chooses how to pay their yearly subscription (phase 2, P2-5).
     */
    public function plan(Request $request): RedirectResponse
    {
        $membership = $request->user()->membership;
        abort_if($membership?->activated_at === null, 403);

        $validated = $request->validate([
            'parts' => ['required', 'integer', 'in:'.implode(',', DuesPlan::PARTS)],
        ], ['parts.*' => 'Choose 1, 2, 4 or 10 parts.']);
        $parts = (int) $validated['parts'];

        $changed = DuesPlan::choose($membership, $parts, $request->user());

        $request->session()->flash('payment_notice', [
            'tone' => 'success',
            'message' => $parts === 1
                ? 'Saved: you pay each yearly subscription all at once.'
                : 'Saved: you pay each yearly subscription '.lcfirst(DuesPlan::label($parts)).'.'.($changed > 0 ? ' Your next subscription now shows its parts.' : ''),
        ]);

        return to_route('membership.account');
    }

    /**
     * What the plan section needs: the choice, the options, which
     * subscription it changes and which one keeps its plan because it is
     * already due.
     *
     * @return array<string, mixed>
     */
    private static function planFor(Membership $membership): array
    {
        $subscriptions = Charge::query()->with('payments')
            ->where('user_id', $membership->user_id)
            ->where('kind', ChargeKind::Subscription->value)
            ->whereNull('cancelled_at')
            ->whereNotNull('due_on')
            ->orderBy('due_on')
            ->get()
            ->filter(fn (Charge $charge) => $charge->balance() > 0);
        $upcoming = $subscriptions->first(fn (Charge $charge) => $charge->due_on->isFuture());
        $alreadyDue = $subscriptions->first(fn (Charge $charge) => ! $charge->due_on->isFuture());

        return [
            'parts' => (string) ($membership->dues_parts ?: 1),
            'options' => DuesPlan::options($membership),
            'dues' => $membership->grade->annualDues(),
            'applies_from' => $upcoming?->due_on->format('j M Y'),
            'already_due' => $alreadyDue ? [
                'on' => $alreadyDue->due_on->format('j M Y'),
                'label' => DuesPlan::label($alreadyDue->parts),
            ] : null,
        ];
    }
}
