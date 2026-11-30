<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chapter pages (phase 3, P3-4): each state chapter can have a coordinator,
 * a real member staff choose on the Chapters page. Their name shows on the
 * public chapter page while their membership is current.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('states', function (Blueprint $table) {
            $table->foreignId('coordinator_id')->nullable()->after('name')->constrained('memberships')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('states', function (Blueprint $table) {
            $table->dropConstrainedForeignId('coordinator_id');
        });
    }
};
