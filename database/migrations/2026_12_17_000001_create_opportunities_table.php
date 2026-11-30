<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The opportunities board (phase 4, P4-1): scholarships, grants, jobs and
 * consultancies. Editors publish them; current members can suggest one,
 * which waits for the editors ("suggested"). Each has a closing date and
 * can be for members only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opportunities', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('title', 160);
            $table->string('kind', 20);
            $table->string('organisation', 160);
            $table->string('location', 120)->nullable();
            $table->string('summary', 300);
            $table->text('description')->nullable();
            $table->string('apply_url', 500)->nullable();
            $table->string('apply_note', 300)->nullable();
            $table->date('closes_on');
            $table->boolean('members_only')->default(false);
            $table->string('status', 20);
            $table->timestamp('published_at')->nullable();
            $table->foreignId('suggested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('decline_reason', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'closes_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('opportunities');
    }
};
