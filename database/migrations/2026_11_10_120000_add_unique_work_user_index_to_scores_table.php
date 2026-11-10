<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $duplicates = DB::table('scores')
            ->select('work_id', 'user_id')
            ->groupBy('work_id', 'user_id')
            ->havingRaw('COUNT(*) > 1')
            ->get()
            ->count();

        if ($duplicates > 0) {
            throw new RuntimeException(
                "{$duplicates} judge/work pair(s) have more than one score. "
                .'Review them with `php artisan scores:dedupe`, remove the extras with --force, then migrate again.'
            );
        }

        Schema::table('scores', function (Blueprint $table) {
            // One score per judge and work, including soft-deleted rows.
            $table->unique(['work_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::table('scores', function (Blueprint $table) {
            $table->dropUnique(['work_id', 'user_id']);
        });
    }
};
