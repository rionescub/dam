<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Contest dates get a time of day, so a contest can close submissions or
 * judging at an exact hour. Existing end and ceremony dates keep meaning the
 * whole day: they move to 23:59:59.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contests', function ($table) {
            $table->dateTime('start_date')->change();
            $table->dateTime('end_date')->change();
            $table->dateTime('jury_date')->change();
            $table->dateTime('ceremony_date')->change();
            $table->timestamp('results_calculated_at')->nullable()->after('ceremony_date');
        });

        foreach (['end_date', 'ceremony_date'] as $column) {
            DB::table('contests')->whereNotNull($column)->orderBy('id')->each(function ($contest) use ($column) {
                $value = (string) $contest->{$column};

                if (strlen($value) === 10 || str_ends_with($value, '00:00:00')) {
                    DB::table('contests')->where('id', $contest->id)
                        ->update([$column => substr($value, 0, 10).' 23:59:59']);
                }
            });
        }
    }

    public function down(): void
    {
        Schema::table('contests', function ($table) {
            $table->dropColumn('results_calculated_at');
        });

        Schema::table('contests', function ($table) {
            $table->date('start_date')->change();
            $table->date('end_date')->change();
            $table->date('jury_date')->change();
            $table->date('ceremony_date')->change();
        });
    }
};
