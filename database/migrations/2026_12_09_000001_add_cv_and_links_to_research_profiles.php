<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A CV and profile links on the research profile (phase 2, P2-2b). The CV
 * is one PDF on the private `local` disk; `share_cv` lets other current
 * members download it from the directory, off until the member chooses it.
 * `links` holds their Google Scholar, ResearchGate, LinkedIn and website.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('research_profiles', function (Blueprint $table) {
            $table->string('cv_path')->nullable()->after('bio');
            $table->string('cv_name')->nullable()->after('cv_path');
            $table->unsignedInteger('cv_size')->nullable()->after('cv_name');
            $table->timestamp('cv_uploaded_at')->nullable()->after('cv_size');
            $table->boolean('share_cv')->default(false)->after('show_details');
            $table->json('links')->nullable()->after('orcid');
        });
    }

    public function down(): void
    {
        Schema::table('research_profiles', function (Blueprint $table) {
            $table->dropColumn(['cv_path', 'cv_name', 'cv_size', 'cv_uploaded_at', 'share_cv', 'links']);
        });
    }
};
