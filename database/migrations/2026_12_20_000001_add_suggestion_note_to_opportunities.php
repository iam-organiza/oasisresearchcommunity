<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A member's note for the editors with their suggestion: why it is worth
 * sharing, or where they heard of it (PV27 review, 2026-12-01).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('opportunities', function (Blueprint $table) {
            $table->text('suggestion_note')->nullable()->after('decline_reason');
        });
    }

    public function down(): void
    {
        Schema::table('opportunities', function (Blueprint $table) {
            $table->dropColumn('suggestion_note');
        });
    }
};
