<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every membership check another OASIS site makes (OASIS Journals, for its
 * member discount): who asked, how, and what was answered. The email or
 * number asked about is not kept, only the membership it matched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_checks', function (Blueprint $table) {
            $table->id();
            $table->string('source', 30);
            $table->string('matched_by', 20);
            $table->foreignId('membership_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('current')->default(false);
            $table->string('reference', 100)->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['source', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_checks');
    }
};
