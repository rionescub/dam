<?php

namespace App\Services;

use App\Models\User;
use App\Models\Work;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Builds a ZIP of works: each work's file, as {category}/{age group}/{id}_{name},
 * plus works.xlsx: the same sheet as Nova's "Export to Excel", with each
 * work's file name in the ZIP.
 */
class WorksZipExporter
{
    public const LINK_MINUTES = 10;

    public const KEEP_MINUTES = 60;

    /** The folder ZIPs wait in until they are downloaded. */
    public static function directory(): string
    {
        return storage_path('app/exports');
    }

    /**
     * Build the ZIP for $works and return its file name (in directory()).
     *
     * @param  Collection<int, Work>  $works
     */
    public function build(Collection $works, User $user): string
    {
        File::ensureDirectoryExists(self::directory());
        $this->pruneOldZips();

        $name = 'works-'.now()->format('Ymd-His').'-u'.$user->id.'-'.Str::random(8).'.zip';
        $zip = new ZipArchive;

        if ($zip->open(self::directory().'/'.$name, ZipArchive::CREATE) !== true) {
            throw new RuntimeException('Could not create the ZIP file.');
        }

        $disk = Storage::disk('public');
        $files = [];
        $used = [];

        foreach ($works as $work) {
            if ($work->file_path && $disk->exists($work->file_path)) {
                $entry = $this->entryName($work, $used);
                $zip->addFile($disk->path($work->file_path), $entry);
                // Images are compressed already: storing them is much faster
                $zip->setCompressionName($entry, ZipArchive::CM_STORE);
                $files[$work->id] = $entry;
            } elseif ($work->file_path) {
                $files[$work->id] = 'file missing';
            } else {
                $files[$work->id] = $work->video_url ? 'video (link in Image / video)' : 'no file';
            }
        }

        $spreadsheet = app(WorksSpreadsheet::class);
        $base = tempnam(sys_get_temp_dir(), 'works');
        $sheet = $base.'.xlsx';
        $spreadsheet->write($spreadsheet->rows($works, $files), $sheet);
        $zip->addFile($sheet, 'works.xlsx');
        $zip->close();
        @unlink($sheet);
        @unlink($base);

        return $name;
    }

    /** A signed link for the user who built the ZIP, valid for a few minutes. */
    public function downloadUrl(string $name, User $user): string
    {
        return URL::temporarySignedRoute('works-zip.download', now()->addMinutes(self::LINK_MINUTES), [
            'file' => $name,
            'user' => $user->id,
        ]);
    }

    /** {category}/{age group}/{id}_{name}.{ext}, unique within the ZIP. */
    protected function entryName($work, array &$used): string
    {
        $category = Str::slug($work->details?->type ?? '') ?: 'no-category';
        $ageGroup = Str::slug($work->details?->age_group ?? '') ?: 'no-age-group';
        $title = Str::slug($work->name ?? '') ?: 'work';
        $extension = pathinfo($work->file_path, PATHINFO_EXTENSION) ?: 'bin';

        $entry = "{$category}/{$ageGroup}/{$work->id}_{$title}.{$extension}";

        for ($i = 2; isset($used[$entry]); $i++) {
            $entry = "{$category}/{$ageGroup}/{$work->id}_{$title}-{$i}.{$extension}";
        }

        $used[$entry] = true;

        return $entry;
    }

    /** ZIPs nobody downloaded are removed when the next one is built. */
    protected function pruneOldZips(): void
    {
        foreach (File::glob(self::directory().'/works-*.zip') as $file) {
            if (File::lastModified($file) < now()->subMinutes(self::KEEP_MINUTES)->getTimestamp()) {
                File::delete($file);
            }
        }
    }
}
