<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Events (phase 3, P3-1): the three induction events, workshops and
 * webinars. Prices are whole naira; 0 is free. `public_price` is set only
 * for events open to everyone. `online_link` is never shown publicly; only
 * people registered for the event see it (P3-2).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('title');
            $table->string('kind', 20);
            $table->string('format', 20);
            $table->string('access', 20);
            $table->string('summary', 300);
            $table->text('description')->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('venue')->nullable();
            $table->foreignId('state_id')->nullable()->constrained()->nullOnDelete();
            $table->string('online_link', 500)->nullable();
            $table->unsignedInteger('member_price')->default(0);
            $table->unsignedInteger('public_price')->nullable();
            $table->unsignedInteger('capacity')->nullable();
            $table->decimal('cpd_hours', 4, 1)->default(0);
            $table->string('status', 20)->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('events');
    }
};
