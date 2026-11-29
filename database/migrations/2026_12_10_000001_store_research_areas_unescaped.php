<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Research areas saved before json:unicode spelled accents as \u escapes
 * ("Yorùbá"), which the directory's search cannot match on
 * MariaDB. Re-save them as written; the values themselves do not change.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('research_profiles')->whereNotNull('areas')->orderBy('id')->each(function (object $profile): void {
            $areas = json_decode((string) $profile->areas, true);
            if (is_array($areas)) {
                DB::table('research_profiles')->where('id', $profile->id)
                    ->update(['areas' => json_encode(array_values($areas), JSON_UNESCAPED_UNICODE)]);
            }
        });
    }

    public function down(): void
    {
        // Nothing to undo: the escaped and unescaped forms hold the same values.
    }
};
