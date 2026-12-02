<?php

namespace App\Services;

use App\Models\Score;
use App\Models\User;
use App\Models\Work;
use App\Nova\Filters\ContestFilter;
use App\Nova\Work as NovaWork;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Style\Style;
use Rap2hpoutre\FastExcel\FastExcel;

/**
 * One Excel sheet with everything about a set of works: the work, the
 * participant and their contact details, the result, and every judge's scores
 * in their own columns. Sorted as the results are: contest, category, age
 * group, rank. Used by Nova's "Export to Excel" and inside the works ZIP.
 */
class WorksSpreadsheet
{
    public const LINK_MINUTES = 10;

    public const KEEP_MINUTES = 60;

    protected const CRITERIA = [
        'creativity_score' => 'creativity',
        'link_score' => 'link',
        'aesthetic_score' => 'aesthetic',
        'total_score' => 'total',
    ];

    /**
     * One row per work, with the same columns for every row.
     *
     * @param  Collection<int, Work>  $works
     * @param  array<int, string>  $extra  extra values per work id, e.g. the file's name in the ZIP
     * @return array<int, array<string, mixed>>
     */
    public function rows(Collection $works, array $extra = [], string $extraColumn = 'ZIP file'): array
    {
        $works = $this->sorted((new EloquentCollection($works->all()))->loadMissing(['details', 'user', 'contest']));

        $scores = Score::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->whereIn('work_id', $works->modelKeys())
            ->get()
            ->groupBy('work_id');

        $judges = User::withoutGlobalScopes()
            ->whereIn('id', $scores->flatten()->pluck('user_id')->unique())
            ->orderBy('first_name')->orderBy('last_name')->orderBy('id')
            ->get();

        // Column names per judge; two judges with the same name get their id added
        $names = $judges->mapWithKeys(fn (User $judge) => [$judge->id => self::judgeName($judge)]);
        $names = $names->map(fn ($name, $id) => $names->filter(fn ($other) => $other === $name)->count() > 1 ? "{$name} (#{$id})" : $name);

        return $works->map(function (Work $work) use ($scores, $judges, $names, $extra, $extraColumn) {
            $details = $work->details;
            $workScores = $scores->get($work->id, collect())->keyBy('user_id');

            $row = [
                'ID' => $work->id,
                'Contest' => $work->contest ? ContestFilter::label($work->contest) : '',
                'Category' => NovaWork::categoryLabel($details?->type) ?? '',
                'Age group' => $details?->age_group ?? '',
                'Rank' => $work->rank ?? '',
                'Award rank' => $work->award_rank ?? '',
                'Total score' => $work->total_score ?? '',
                'Scores given' => $workScores->count(),
                'All scores finalized' => $workScores->isEmpty() ? '' : ($workScores->every->is_finalized ? 'yes' : 'no'),
                'Title' => $work->name ?? '',
                'English title' => $work->title_en ?? '',
                'Description' => $work->description ?? '',
                'English description' => $work->description_en ?? '',
                'Image / video' => $work->file_path ? asset('storage/'.$work->file_path) : ($work->video_url ?? ''),
                'Participant' => $details?->full_name ?? '',
                'Class / year' => $details?->year ?? '',
                'Account name' => trim(($work->user?->first_name ?? '').' '.($work->user?->last_name ?? '')),
                'Email' => $work->user?->email ?? '',
                'Phone' => $details?->phone ?? '',
                'School' => $details?->school ?? '',
                'School address' => $details?->school_address ?? '',
                'School director' => $details?->school_director ?? '',
                'Mentor' => $details?->mentor ?? '',
                'City' => $details?->city ?? '',
                'County' => $details?->county ?? '',
                'Country' => $details?->country ?? '',
                'Submitted at' => $work->created_at?->format('Y-m-d H:i') ?? '',
            ];

            if ($extra !== []) {
                $row[$extraColumn] = $extra[$work->id] ?? '';
            }

            foreach ($judges as $judge) {
                $score = $workScores->get($judge->id);
                $name = $names[$judge->id];

                foreach (self::CRITERIA as $column => $label) {
                    $row["{$name}: {$label}"] = $score?->{$column} ?? '';
                }
            }

            return $row;
        })->values()->all();
    }

    /** Write the rows to an .xlsx file at $path, with a bold header row and sized columns. */
    public function write(array $rows, string $path): void
    {
        (new FastExcel(collect($rows)))
            ->headerStyle((new Style)->setFontBold())
            ->autoSizeColumns(true, 50.0, 6.0)
            ->export($path);
    }

    /**
     * Build the file for $works in the exports folder and return its name.
     *
     * @param  Collection<int, Work>  $works
     */
    public function build(Collection $works, User $user): string
    {
        File::ensureDirectoryExists(WorksZipExporter::directory());
        $this->pruneOld();

        $name = 'works-'.now()->format('Ymd-His').'-u'.$user->id.'-'.Str::random(8).'.xlsx';
        $this->write($this->rows($works), WorksZipExporter::directory().'/'.$name);

        return $name;
    }

    /** A signed link for the user who built the file, valid for a few minutes. */
    public function downloadUrl(string $name, User $user): string
    {
        return URL::temporarySignedRoute('works-zip.download', now()->addMinutes(self::LINK_MINUTES), [
            'file' => $name,
            'user' => $user->id,
        ]);
    }

    /**
     * @param  Collection<int, Work>  $works
     * @return Collection<int, Work>
     */
    protected function sorted(Collection $works): Collection
    {
        return $works->sortBy([
            fn ($a, $b) => $a->contest_id <=> $b->contest_id,
            fn ($a, $b) => ($a->details?->type ?? '') <=> ($b->details?->type ?? ''),
            // Youngest first, as on the rate page: "6-11" before "12-18"
            fn ($a, $b) => self::ageGroupStart($a) <=> self::ageGroupStart($b),
            fn ($a, $b) => ($a->rank ?? PHP_INT_MAX) <=> ($b->rank ?? PHP_INT_MAX),
            fn ($a, $b) => ($b->total_score ?? 0) <=> ($a->total_score ?? 0),
            fn ($a, $b) => $a->id <=> $b->id,
        ])->values();
    }

    protected static function ageGroupStart(Work $work): int
    {
        return preg_match('/^\s*(\d+)/', (string) $work->details?->age_group, $match) ? (int) $match[1] : PHP_INT_MAX;
    }

    protected static function judgeName(User $judge): string
    {
        return trim("{$judge->first_name} {$judge->last_name}") ?: $judge->email;
    }

    /** Files nobody downloaded are removed when the next one is built. */
    protected function pruneOld(): void
    {
        foreach (File::glob(WorksZipExporter::directory().'/works-*.xlsx') as $file) {
            if (File::lastModified($file) < now()->subMinutes(self::KEEP_MINUTES)->getTimestamp()) {
                File::delete($file);
            }
        }
    }
}
