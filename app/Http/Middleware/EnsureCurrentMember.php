<?php

namespace App\Http\Middleware;

use App\Membership\LockedFeature;
use App\Membership\MemberAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Member-only areas (the member directory, phase 2): current members, that
 * is, active and not lapsed, and admins (MemberAccess::opensMemberAreas).
 * Anyone else goes back to My membership,
 * which tells them what to do to become current.
 */
class EnsureCurrentMember
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null || ! MemberAccess::opensMemberAreas($user)) {
            // Shown, not hidden: what the directory offers and what they need first.
            return LockedFeature::render('directory')->toResponse($request);
        }

        return $next($request);
    }
}
