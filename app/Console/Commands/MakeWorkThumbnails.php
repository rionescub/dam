<?php

namespace App\Console\Commands;

use App\Models\Work;
use App\Services\Thumbnails;
use Illuminate\Console\Command;

/**
 * Thumbnails for works uploaded before they were made on upload (or whose
 * thumbnail is missing). New uploads get one automatically.
 */
class MakeWorkThumbnails extends Command
{
    protected $signature = 'works:thumbnails {--force : Make them again for every work}';

    protected $description = 'Make the missing thumbnails of works\' images';

    public function handle(Thumbnails $thumbnails): int
    {
        $made = 0;
        $skipped = 0;

        $query = Work::withoutGlobalScopes()->withTrashed()->whereNotNull('file_path');

        if (! $this->option('force')) {
            $query->whereNull('thumbnail_path');
        }

        $query->orderBy('id')->chunkById(100, function ($works) use ($thumbnails, &$made, &$skipped) {
            foreach ($works as $work) {
                $path = $thumbnails->make($work->file_path);

                if ($path === null) {
                    $skipped++;

                    continue;
                }

                // Without events: saving() would make it a second time
                Work::withoutGlobalScopes()->whereKey($work->id)->update(['thumbnail_path' => $path]);
                $made++;
            }
        });

        $this->info("Thumbnails made: {$made}. Skipped (PDF, missing or unreadable file): {$skipped}.");

        return self::SUCCESS;
    }
}
