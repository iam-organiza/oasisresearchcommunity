<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Service requests at member rates (phase 4, P4-3): a member describes what
 * they need, the Registrar quotes a price, and accepting it puts a charge
 * on the member's account. Once paid, OASIS does the work and marks it
 * completed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('service', 30);
            $table->text('details');
            $table->date('needed_by')->nullable();
            $table->string('status', 20)->index();
            $table->unsignedInteger('quote_amount')->nullable();
            $table->text('quote_note')->nullable();
            $table->timestamp('quoted_at')->nullable();
            $table->foreignId('quoted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('charge_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->text('completion_note')->nullable();
            $table->string('decline_reason', 1000)->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_requests');
    }
};
