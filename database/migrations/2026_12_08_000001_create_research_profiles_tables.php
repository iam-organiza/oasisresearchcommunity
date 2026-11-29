<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A member's research profile (phase 2, P2-2): where they work, what they
 * research, their ORCID, a short bio and their publications, plus their
 * choices for the member directory. `listed` puts their name, grade and
 * chapter in the directory (what the application's consent covered);
 * `show_details` adds the rest, only when they choose it.
 *
 * Existing members start from the application they were admitted on.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('research_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('institution', 150)->nullable();
            $table->string('department', 150)->nullable();
            $table->string('position', 150)->nullable();
            $table->json('areas')->nullable();
            $table->string('orcid', 19)->nullable();
            $table->text('bio')->nullable();
            $table->boolean('listed')->default(false);
            $table->boolean('show_details')->default(false);
            $table->timestamps();
        });

        Schema::create('member_publications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 300);
            $table->string('venue', 200);
            $table->unsignedSmallInteger('year');
            $table->string('link', 500)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
            $table->index(['user_id', 'position']);
        });

        $now = now();
        DB::table('memberships')->whereNotNull('membership_application_id')->orderBy('id')
            ->each(function (object $membership) use ($now): void {
                $application = DB::table('membership_applications')->where('id', $membership->membership_application_id)->first();
                if ($application === null || DB::table('research_profiles')->where('user_id', $membership->user_id)->exists()) {
                    return;
                }
                DB::table('research_profiles')->insert([
                    'user_id' => $membership->user_id,
                    'institution' => $application->institution,
                    'department' => $application->department,
                    'position' => $application->current_role,
                    'listed' => (bool) $application->directory_consent,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                DB::table('application_publications')->where('membership_application_id', $application->id)->orderBy('position')->get()
                    ->each(fn (object $publication) => DB::table('member_publications')->insert([
                        'user_id' => $membership->user_id,
                        'title' => $publication->title,
                        'venue' => $publication->venue,
                        'year' => $publication->year,
                        'link' => $publication->link,
                        'position' => $publication->position,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]));
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_publications');
        Schema::dropIfExists('research_profiles');
    }
};
