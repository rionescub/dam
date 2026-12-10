<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Video link checks (PLAN-2027.md 6b). Only nullable columns, so main's code,
 * which doesn't know them, keeps working on a migrated database.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('works', function (Blueprint $table) {
            // ok, unverified, too_long, private, not_embeddable, not_found, folder, not_video, unsupported
            $table->string('video_status', 20)->nullable()->after('video_url');
            $table->unsignedInteger('video_duration')->nullable()->after('video_status'); // seconds
            $table->timestamp('video_checked_at')->nullable()->after('video_duration');
        });

        Schema::table('contests', function (Blueprint $table) {
            // null = the default limit (config services.video.max_seconds, 60)
            $table->unsignedSmallInteger('max_video_seconds')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('works', function (Blueprint $table) {
            $table->dropColumn(['video_status', 'video_duration', 'video_checked_at']);
        });

        Schema::table('contests', function (Blueprint $table) {
            $table->dropColumn('max_video_seconds');
        });
    }
};
