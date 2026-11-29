<?php

namespace App\Membership;

use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Finding a member on the register the way people type it: a number with
 * the surname (the public check and OASIS Journals), or an account email
 * (OASIS Journals). Only memberships with a number are on the register.
 */
final class MemberLookup
{
    /**
     * The member with this number, if the surname matches too; a wrong
     * number and a wrong surname are the same miss.
     */
    public static function byNumberAndSurname(string $number, string $surname): ?Membership
    {
        $membership = Membership::query()
            ->with('user')
            ->whereNotNull('number')
            ->where('number', self::number($number))
            ->first();

        return $membership && self::name($membership->user->last_name) === self::name($surname) ? $membership : null;
    }

    /**
     * The member whose account uses this email.
     */
    public static function byEmail(string $email): ?Membership
    {
        $user = User::query()->whereRaw('lower(email) = ?', [Str::lower(trim($email))])->first();

        return $user ? Membership::query()->with('user')->where('user_id', $user->id)->whereNotNull('number')->first() : null;
    }

    /** "grd/2026/12" or "OASIS/GRD/2026/0012" both become OASIS/GRD/2026/0012. */
    public static function number(string $typed): string
    {
        $number = Str::upper((string) preg_replace('/\s+/', '', $typed));
        $number = Str::start($number, 'OASIS/');

        return (string) preg_replace_callback('#/(\d{1,3})$#', fn (array $m) => '/'.str_pad($m[1], 4, '0', STR_PAD_LEFT), $number);
    }

    /** Surnames compared without case, accents, spaces or hyphens: "Adé-Bayo" matches "adebayo". */
    public static function name(?string $name): string
    {
        return Str::lower((string) preg_replace('/[^a-z]/i', '', Str::ascii((string) $name)));
    }
}
