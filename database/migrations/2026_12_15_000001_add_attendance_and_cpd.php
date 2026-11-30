<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Attendance and CPD (phase 3, P3-3). Staff mark who attended an event;
 * that gives the person an attendance certificate, checked publicly by its
 * `certificate_code`, and counts as verified CPD. Members add activities
 * outside OASIS to their record themselves ("self-recorded").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_registrations', function (Blueprint $table) {
            $table->timestamp('attended_at')->nullable()->after('confirmed_at');
            $table->foreignId('attendance_marked_by')->nullable()->after('attended_at')->constrained('users')->nullOnDelete();
            $table->string('certificate_code', 16)->nullable()->unique()->after('attendance_marked_by');
        });

        Schema::create('cpd_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 200);
            $table->string('provider', 150)->nullable();
            $table->date('activity_on');
            $table->decimal('hours', 5, 1);
            $table->string('note', 1000)->nullable();
            $table->timestamps();
            $table->index(['user_id', 'activity_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cpd_entries');
        Schema::table('event_registrations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('attendance_marked_by');
            $table->dropUnique(['certificate_code']);
            $table->dropColumn(['attended_at', 'certificate_code']);
        });
    }
};
