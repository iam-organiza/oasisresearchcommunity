<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A member asking to move up a grade (phase 2, P2-4): the grade they ask
 * for, why, and files that show it (a degree, new publications). The
 * Registrar approves it, which offers the upgrade at the usual price as an
 * "Upgrade to …" charge, or declines it with a reason.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('upgrade_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('membership_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('current_grade', 20);
            $table->string('requested_grade', 20);
            $table->text('reason');
            // pending, approved, declined, withdrawn
            $table->string('status', 20)->default('pending');
            $table->string('approved_grade', 20)->nullable();
            $table->text('decision_note')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('charge_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });

        Schema::create('upgrade_request_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('upgrade_request_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type', 100);
            $table->unsignedInteger('size');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('upgrade_request_documents');
        Schema::dropIfExists('upgrade_requests');
    }
};
