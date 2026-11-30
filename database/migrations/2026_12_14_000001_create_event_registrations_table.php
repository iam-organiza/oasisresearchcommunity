<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Registering for events (phase 3, P3-2). A paid place is a charge on the
 * person's account like any other fee, so it is paid online or recorded by
 * the Registrar the usual way; the place is confirmed once that charge is
 * settled. `price` and `rate` are fixed when the person registers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('charges', function (Blueprint $table) {
            $table->foreignId('event_id')->nullable()->after('membership_id')->constrained()->nullOnDelete();
        });

        Schema::create('event_registrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('charge_id')->nullable()->constrained()->nullOnDelete();
            $table->string('rate', 10);
            $table->unsignedInteger('price');
            $table->string('status', 20)->index();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
            $table->unique(['event_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_registrations');
        Schema::table('charges', function (Blueprint $table) {
            $table->dropConstrainedForeignId('event_id');
        });
    }
};
