<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Free-test quota rule (2026-12-17): submitted attempts on tests
 * marked is_free count toward the distinct-test cap per module.
 * Before this rule they were stored with used_free_quota = false,
 * so backfill the marking for existing attempts. No schema change.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('test_attempts')
            ->where('status', 'submitted')
            ->whereIn('test_id', DB::table('tests')->where('is_free', true)->select('id'))
            ->update(['used_free_quota' => true]);
    }

    public function down(): void
    {
        // Not reversible: backfilled rows cannot be told apart from
        // attempts marked under the new rule.
    }
};
