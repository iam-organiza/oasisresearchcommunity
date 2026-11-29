<?php

namespace App\Membership;

use App\Account\Upgrades;
use App\Enums\Account\ChargeKind;
use App\Enums\Membership\Grade;
use App\Models\Charge;
use App\Models\Membership;
use App\Models\UpgradeRequest;
use App\Models\User;
use App\Notifications\Membership\UpgradeRequestDeclined;
use App\Notifications\Membership\UpgradeRequestWaiting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Members asking to move up a grade (phase 2, P2-4). A current member asks
 * for a higher grade with their reasons and evidence; the Registrar
 * approves it, which offers the upgrade at the usual price (Upgrades::offer:
 * an "Upgrade to …" charge, and the grade changes once it is paid), or
 * declines it with a reason the member sees. One request at a time, and
 * none while an upgrade is already waiting to be paid.
 */
final class UpgradeRequests
{
    /**
     * Why they cannot ask now, or null when they can.
     */
    public static function blocked(Membership $membership): ?string
    {
        return match (true) {
            ! $membership->isActive() => 'You can ask to move up while you are a current member.',
            Upgrades::higherGrades($membership) === [] => 'You are already a Fellow, the highest grade.',
            self::pending($membership) !== null => 'Your request is waiting for the Registrar.',
            self::openUpgradeCharge($membership) => 'An upgrade is already waiting to be paid on your fees and payments page.',
            default => null,
        };
    }

    public static function pending(Membership $membership): ?UpgradeRequest
    {
        return UpgradeRequest::query()->where('membership_id', $membership->id)->where('status', 'pending')->latest('id')->first();
    }

    /**
     * @param  list<UploadedFile>  $files
     */
    public static function submit(Membership $membership, Grade $grade, string $reason, array $files): UpgradeRequest
    {
        if (($why = self::blocked($membership)) !== null) {
            throw ValidationException::withMessages(['grade' => $why]);
        }
        if (! in_array($grade, Upgrades::higherGrades($membership), true)) {
            throw ValidationException::withMessages(['grade' => 'Choose a grade above your current one.']);
        }

        $request = DB::transaction(function () use ($membership, $grade, $reason, $files): UpgradeRequest {
            $request = UpgradeRequest::query()->create([
                'membership_id' => $membership->id,
                'user_id' => $membership->user_id,
                'current_grade' => $membership->grade,
                'requested_grade' => $grade,
                'reason' => $reason,
            ]);
            foreach ($files as $file) {
                $request->documents()->create([
                    'path' => (string) $file->store("upgrade-requests/{$request->id}", 'local'),
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'mime_type' => (string) $file->getMimeType(),
                    'size' => (int) $file->getSize(),
                ]);
            }

            return $request;
        });

        MembershipMail::send(MembershipMail::registrars(), new UpgradeRequestWaiting($request));

        return $request;
    }

    /**
     * The member takes it back; its files go with it.
     */
    public static function withdraw(UpgradeRequest $request): void
    {
        DB::transaction(function () use ($request): void {
            self::lockPending($request);
            $request->forceFill(['status' => 'withdrawn', 'decided_at' => now()])->save();
            $request->documents->each->delete();
        });
    }

    /**
     * Approves at the grade they asked for or another one above their own:
     * the upgrade is offered at the usual price and they are emailed.
     */
    public static function approve(UpgradeRequest $request, Grade $grade, ?string $note, User $registrar): Charge
    {
        return DB::transaction(function () use ($request, $grade, $note, $registrar): Charge {
            self::lockPending($request);
            $membership = $request->membership()->firstOrFail();
            $charge = Upgrades::offer($membership, $grade, false, $registrar, requested: true);
            $request->forceFill([
                'status' => 'approved',
                'approved_grade' => $grade,
                'decision_note' => $note,
                'decided_by' => $registrar->id,
                'decided_at' => now(),
                'charge_id' => $charge->id,
            ])->save();

            return $charge;
        });
    }

    public static function decline(UpgradeRequest $request, string $reason, User $registrar): void
    {
        DB::transaction(function () use ($request, $reason, $registrar): void {
            self::lockPending($request);
            $request->forceFill([
                'status' => 'declined',
                'decision_note' => $reason,
                'decided_by' => $registrar->id,
                'decided_at' => now(),
            ])->save();
        });

        MembershipMail::send($request->user, new UpgradeRequestDeclined($request));
    }

    /**
     * Re-reads the request under a lock, so two decisions at once cannot both go through.
     */
    private static function lockPending(UpgradeRequest $request): void
    {
        $fresh = UpgradeRequest::query()->lockForUpdate()->findOrFail($request->id);
        if (! $fresh->isPending()) {
            throw ValidationException::withMessages(['decision' => 'This request has already been dealt with.']);
        }
    }

    private static function openUpgradeCharge(Membership $membership): bool
    {
        return Charge::query()->where('user_id', $membership->user_id)->where('kind', ChargeKind::Upgrade->value)
            ->whereNull('cancelled_at')->whereNull('applied_at')->exists();
    }
}
