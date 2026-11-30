<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Members writing for the Knowledge Base (phase 4, P4-2). A member's post
 * stays here while they write it and the editors review it. Publishing it
 * creates an ordinary Knowledge Base post credited to the member
 * (`post_id`), which the editors look after from then on.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 200);
            $table->string('excerpt', 300)->nullable();
            $table->longText('content');
            $table->foreignId('post_category_id')->nullable()->constrained('post_categories')->nullOnDelete();
            $table->string('status', 20)->index();
            $table->text('editor_note')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('post_id')->nullable()->unique()->constrained('posts')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_posts');
    }
};
