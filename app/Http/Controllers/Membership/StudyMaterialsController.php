<?php

namespace App\Http\Controllers\Membership;

use App\Http\Controllers\Controller;
use App\Membership\LockedFeature;
use App\Membership\MemberAccess;
use App\Models\PrepMaterial;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Study materials (2026-12-29): the exam prep materials, open to current
 * members and admins at any time, not only while they sit the exam.
 * Anyone else sees the page locked, with what they need first; applicants
 * who paid the exam fee also find them on their exam page.
 */
class StudyMaterialsController extends Controller
{
    public function index(Request $request): Response
    {
        if (! MemberAccess::opensMemberAreas($request->user())) {
            return LockedFeature::render('materials');
        }

        return Inertia::render('membership/study-materials', [
            'materials' => PrepMaterial::listed(),
        ]);
    }
}
