<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * A code that cannot be guessed, for the QR on a member's certificate and
 * card: it opens their public check at /verify/{code}. Membership numbers
 * run in order, so the number itself is never enough to open a check.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('memberships', function (Blueprint $table) {
            $table->string('verify_code', 40)->nullable()->unique()->after('number');
        });

        DB::table('memberships')->whereNull('verify_code')->orderBy('id')->pluck('id')
            ->each(fn (int $id) => DB::table('memberships')->where('id', $id)->update(['verify_code' => Str::lower(Str::random(32))]));
    }

    public function down(): void
    {
        Schema::table('memberships', function (Blueprint $table) {
            $table->dropUnique(['verify_code']);
            $table->dropColumn('verify_code');
        });
    }
};
