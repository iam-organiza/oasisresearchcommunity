<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Member-only areas (the member directory, phase 2): current members only,
 * that is, active and not lapsed. Anyone else goes back to My membership,
 * which tells them what to do to become current.
 */
class EnsureCurrentMember
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->membership()->whereNotNull('activated_at')->whereNull('lapsed_at')->exists() !== true) {
            Inertia::flash('toast', ['type' => 'info', 'message' => 'The member directory is open to current members.']);

            return to_route('membership.show');
        }

        return $next($request);
    }
}
