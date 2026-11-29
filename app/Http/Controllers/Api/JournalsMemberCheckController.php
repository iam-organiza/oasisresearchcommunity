<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Membership\MemberLookup;
use App\Models\MemberCheck;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * OASIS Journals asks whether an author is a current member, for the 50%
 * member discount on its publication fee (OASIS, 2026-11-29). It sends the
 * author's account email, or a membership number with their surname, and
 * gets back only whether they are on the register, whether they are current
 * today, and their number and grade: no name, no contact details.
 *
 * POST /api/journals/member-check, JSON body, signed (VerifyJournalsSignature):
 *   {"email": "...", "number": "...", "surname": "...", "reference": "article ref"}
 * Answer: {"member": bool, "current": bool, "number": ?, "grade": ?, "checked_at": ISO 8601}
 */
class JournalsMemberCheckController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['nullable', 'required_without:number', 'email', 'max:255'],
            'number' => ['nullable', 'required_without:email', 'string', 'max:40'],
            'surname' => ['nullable', 'required_with:number', 'string', 'max:100'],
            'reference' => ['nullable', 'string', 'max:100'],
        ]);

        // The email first (no typing needed); then the number the author gave, if any.
        [$membership, $matchedBy] = match (true) {
            ! empty($data['email']) && ($found = MemberLookup::byEmail($data['email'])) !== null => [$found, 'email'],
            ! empty($data['number']) && ($found = MemberLookup::byNumberAndSurname($data['number'], (string) $data['surname'])) !== null => [$found, 'number'],
            default => [null, 'none'],
        };

        $current = $membership?->standing() === 'current';

        MemberCheck::query()->create([
            'source' => 'journals',
            'matched_by' => $matchedBy,
            'membership_id' => $membership?->id,
            'current' => $current,
            'reference' => $data['reference'] ?? null,
            'ip' => $request->ip(),
        ]);

        return response()->json([
            'member' => $membership !== null,
            'current' => $current,
            'number' => $membership?->number,
            'grade' => $membership?->grade->label(),
            'checked_at' => now()->toIso8601String(),
        ]);
    }
}
