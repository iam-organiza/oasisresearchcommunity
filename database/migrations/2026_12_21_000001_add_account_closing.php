<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Keeping records after an account is deleted (privacy policy answers,
 * 2026-12-08): someone on the register, or with payments or service
 * requests, has their account closed instead of deleted. The user row
 * keeps only their name, so the register entry and the payment records
 * survive; everything else of theirs goes. The membership is marked left.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('closed_at')->nullable()->index()->after('newsletter_opted_out_at');
        });
        Schema::table('memberships', function (Blueprint $table) {
            $table->timestamp('left_at')->nullable()->after('lapsed_at');
        });
    }

    public function down(): void
    {
        Schema::table('memberships', function (Blueprint $table) {
            $table->dropColumn('left_at');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['closed_at']);
            $table->dropColumn('closed_at');
        });
    }
};
