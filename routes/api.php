<?php

use App\Http\Controllers\Api\JournalsMemberCheckController;
use App\Http\Middleware\VerifyJournalsSignature;
use Illuminate\Support\Facades\Route;

// Server-to-server, signed with a shared secret; no session or cookies.
Route::post('journals/member-check', JournalsMemberCheckController::class)
    ->middleware([VerifyJournalsSignature::class, 'throttle:60,1'])
    ->name('api.journals.member-check');
