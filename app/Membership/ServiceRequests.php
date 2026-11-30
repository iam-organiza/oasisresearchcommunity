<?php

namespace App\Membership;

use App\Account\Account;
use App\Enums\Account\ChargeKind;
use App\Enums\Services\RequestStatus;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Notifications\Services\ServiceCompleted;
use App\Notifications\Services\ServiceDeclined;
use App\Notifications\Services\ServiceQuoteAccepted;
use App\Notifications\Services\ServiceQuoted;
use App\Notifications\Services\ServiceRequested;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Service requests at member rates (phase 4, P4-3). Priced by quote per
 * request (user's decision, 2026-11-30): the member describes the need,
 * the Registrar quotes, and accepting the quote adds a "Service fee" to
 * the member's account, paid online or by bank transfer like any fee. Once
 * it is paid the request is in progress until the Registrar marks it done.
 */
final class ServiceRequests
{
    /** Open requests a member can have at once. */
    public const MAX_OPEN = 5;

    public static function canRequest(User $user): bool
    {
        return EventRegistrations::isCurrentMember($user);
    }

    /**
     * @param  array{service: string, details: string, needed_by: string|null}  $data
     */
    public static function request(User $user, array $data): ServiceRequest
    {
        if (! self::canRequest($user)) {
            throw ValidationException::withMessages(['details' => 'Service requests at member rates are for current members.']);
        }
        $open = ServiceRequest::query()->where('user_id', $user->id)
            ->whereIn('status', [RequestStatus::Sent->value, RequestStatus::Quoted->value])->count();
        if ($open >= self::MAX_OPEN) {
            throw ValidationException::withMessages(['details' => 'You have '.self::MAX_OPEN.' requests waiting. Please wait for them to be answered.']);
        }

        $request = new ServiceRequest($data);
        $request->forceFill(['user_id' => $user->id, 'status' => RequestStatus::Sent])->save();
        MembershipMail::send(MembershipMail::registrars(), new ServiceRequested($request));

        return $request;
    }

    /** The Registrar's price, at the member rate. Can be changed until the member accepts. */
    public static function quote(ServiceRequest $request, int $amount, string $note, User $staff): void
    {
        if (! in_array($request->status, [RequestStatus::Sent, RequestStatus::Quoted], true)) {
            throw ValidationException::withMessages(['quote_amount' => 'This request can no longer be quoted.']);
        }
        $request->forceFill([
            'status' => RequestStatus::Quoted,
            'quote_amount' => $amount,
            'quote_note' => $note,
            'quoted_at' => now(),
            'quoted_by' => $staff->id,
        ])->save();
        MembershipMail::send($request->user, new ServiceQuoted($request));
    }

    /** The member accepts the quote: the fee goes on their account to pay. */
    public static function accept(ServiceRequest $request): void
    {
        if ($request->status !== RequestStatus::Quoted || $request->quote_amount === null) {
            throw ValidationException::withMessages(['accept' => 'There is no quote to accept.']);
        }

        DB::transaction(function () use ($request): void {
            $charge = Account::addCharge($request->user, ChargeKind::Service, (int) $request->quote_amount, $request->user);
            $request->forceFill(['status' => RequestStatus::Accepted, 'charge_id' => $charge->id, 'accepted_at' => now()])->save();
            // A free quote (0) is settled at once.
            self::sync($request->user);
        });

        MembershipMail::send(MembershipMail::registrars(), new ServiceQuoteAccepted($request->refresh()));
    }

    /** The member says no: before a quote, or to the quote. */
    public static function withdraw(ServiceRequest $request): void
    {
        if (! in_array($request->status, [RequestStatus::Sent, RequestStatus::Quoted], true)) {
            throw ValidationException::withMessages(['withdraw' => 'This request can no longer be withdrawn here. Contact the Registrar.']);
        }
        $request->forceFill(['status' => RequestStatus::Withdrawn, 'closed_at' => now()])->save();
    }

    /**
     * OASIS cannot take it on. Allowed until it is paid; an unpaid fee is
     * taken off the member's account.
     */
    public static function decline(ServiceRequest $request, string $reason, User $staff): void
    {
        if (! in_array($request->status, [RequestStatus::Sent, RequestStatus::Quoted, RequestStatus::Accepted], true)) {
            throw ValidationException::withMessages(['decline_reason' => 'A paid request cannot be declined here. Refund it from the account first.']);
        }

        DB::transaction(function () use ($request, $reason, $staff): void {
            $charge = $request->charge()->with('payments')->first();
            if ($charge !== null && ! $charge->isCancelled()) {
                if ($charge->paidAmount() > 0) {
                    throw ValidationException::withMessages(['decline_reason' => 'Payments are recorded against this request. Void them first.']);
                }
                Account::cancel($charge, 'Service request declined.', $staff);
            }
            $request->forceFill(['status' => RequestStatus::Declined, 'decline_reason' => $reason, 'closed_at' => now()])->save();
        });

        MembershipMail::send($request->user, new ServiceDeclined($request));
    }

    public static function complete(ServiceRequest $request, string $note): void
    {
        if ($request->status !== RequestStatus::InProgress) {
            throw ValidationException::withMessages(['completion_note' => 'Only a paid request in progress can be marked completed.']);
        }
        $request->forceFill(['status' => RequestStatus::Completed, 'completion_note' => $note, 'completed_at' => now(), 'closed_at' => now()])->save();
        MembershipMail::send($request->user, new ServiceCompleted($request));
    }

    /**
     * Brings a member's requests in line with their account: a request whose
     * fee is settled is in progress; one whose payment was voided goes back
     * to waiting for payment. Called after every change to an account.
     */
    public static function sync(User $user): void
    {
        $requests = ServiceRequest::query()->where('user_id', $user->id)
            ->whereIn('status', [RequestStatus::Accepted->value, RequestStatus::InProgress->value])
            ->whereNotNull('charge_id')
            ->with('charge.payments')
            ->get();

        foreach ($requests as $request) {
            $charge = $request->charge;
            if ($charge === null) {
                continue;
            }
            if ($request->status === RequestStatus::Accepted && $charge->isSettled()) {
                $request->forceFill(['status' => RequestStatus::InProgress])->save();
            } elseif ($request->status === RequestStatus::InProgress && ! $charge->isSettled() && ! $charge->isCancelled()) {
                $request->forceFill(['status' => RequestStatus::Accepted])->save();
            }
        }
    }
}
