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
        // MySQL drops its own index for the work_id foreign key once the unique
        // index covers work_id, so the key needs another one before dropping it.
        $workIdIndexed = collect(Schema::getIndexes('scores'))
            ->contains(fn ($index) => ($index['columns'][0] ?? null) === 'work_id'
                && $index['name'] !== 'scores_work_id_user_id_unique');

        Schema::table('scores', function (Blueprint $table) use ($workIdIndexed) {
            if (! $workIdIndexed) {
                $table->index('work_id');
            }

            $table->dropUnique(['work_id', 'user_id']);
        });
    }
};
