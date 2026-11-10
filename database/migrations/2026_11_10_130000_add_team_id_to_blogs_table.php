<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * blogs.team_id existed on the servers but in no migration, so fresh
 * databases (tests, new installs) had no column the blog API filters on.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('blogs', 'team_id')) {
            Schema::table('blogs', function (Blueprint $table) {
                $table->foreignId('team_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
            });
        }

        // Blogs added in Nova never got a team: give them their author's
        foreach (DB::table('blogs')->whereNull('team_id')->get(['id', 'user_id']) as $blog) {
            $teamId = DB::table('users')->where('id', $blog->user_id)->value('current_team_id');

            if ($teamId) {
                DB::table('blogs')->where('id', $blog->id)->update(['team_id' => $teamId]);
            }
        }
    }

    public function down(): void
    {
        // Nothing: on the servers the column is older than this migration.
    }
};
