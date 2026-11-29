<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets in only requests signed by OASIS Journals' server, with the secret
 * both sites keep in their .env (OASIS_JOURNALS_SECRET). The signature is
 * HMAC-SHA256 of "<timestamp>\n<raw body>", hex, in X-Oasis-Signature; the
 * Unix timestamp goes in X-Oasis-Timestamp and must be within five minutes,
 * so an old request cannot be sent again later.
 */
class VerifyJournalsSignature
{
    public const WINDOW_SECONDS = 300;

    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('services.journals.secret');

        // Not set up on this server: say so, rather than answering anyone.
        if ($secret === '') {
            return response()->json(['message' => 'Membership checks are not set up on this server.'], 503);
        }

        $timestamp = (string) $request->header('X-Oasis-Timestamp', '');
        $signature = (string) $request->header('X-Oasis-Signature', '');

        if (! ctype_digit($timestamp) || abs(time() - (int) $timestamp) > self::WINDOW_SECONDS) {
            return response()->json(['message' => 'Missing or out-of-date timestamp.'], 401);
        }

        $expected = hash_hmac('sha256', $timestamp."\n".$request->getContent(), $secret);

        if (! hash_equals($expected, strtolower($signature))) {
            return response()->json(['message' => 'Bad signature.'], 401);
        }

        return $next($request);
    }
}
