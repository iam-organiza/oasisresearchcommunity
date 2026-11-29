<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paying the yearly subscription in instalments (phase 2, P2-5). The member
 * picks 1, 2, 4 or 10 equal parts (`memberships.dues_parts`); each
 * subscription keeps the plan it was given (`charges.parts`), so a later
 * change only touches subscriptions not yet due. `reminded_part` and
 * `reminded_late_part` are the last part each reminder went for.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('memberships', function (Blueprint $table) {
            $table->unsignedTinyInteger('dues_parts')->default(1)->after('lapsed_at');
        });

        Schema::table('charges', function (Blueprint $table) {
            $table->unsignedTinyInteger('parts')->default(1)->after('due_on');
            $table->unsignedTinyInteger('reminded_part')->nullable()->after('reminded_final_at');
            $table->unsignedTinyInteger('reminded_late_part')->nullable()->after('reminded_part');
        });
    }

    public function down(): void
    {
        Schema::table('charges', function (Blueprint $table) {
            $table->dropColumn(['parts', 'reminded_part', 'reminded_late_part']);
        });

        Schema::table('memberships', function (Blueprint $table) {
            $table->dropColumn('dues_parts');
        });
    }
};
