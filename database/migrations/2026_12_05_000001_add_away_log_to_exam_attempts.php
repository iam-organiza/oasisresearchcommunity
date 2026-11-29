<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How often a candidate left the exam page (another tab, another app, the
 * window minimised) and for how long in all, measured on the server's clock,
 * for the Registrar to see beside the score. It is recorded, not enforced.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exam_attempts', function (Blueprint $table) {
            $table->unsignedSmallInteger('away_count')->default(0)->after('area_scores');
            $table->unsignedInteger('away_seconds')->default(0)->after('away_count');
            $table->timestamp('away_since')->nullable()->after('away_seconds');
        });
    }

    public function down(): void
    {
        Schema::table('exam_attempts', function (Blueprint $table) {
            $table->dropColumn(['away_count', 'away_seconds', 'away_since']);
        });
    }
};
