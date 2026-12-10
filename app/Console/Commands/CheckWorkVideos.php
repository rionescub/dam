<?php

namespace App\Console\Commands;

use App\Models\Contest;
use App\Models\Work;
use App\Services\VideoLinks\VideoLinkChecker;
use Illuminate\Console\Command;

/**
 * Checks the video links of works again, because a participant can make a
 * video private or delete it after submitting. By default: contests whose
 * submissions are closed and whose ceremony hasn't passed yet (what judges
 * are about to watch). Scheduled daily.
 */
class CheckWorkVideos extends Command
{
    protected $signature = 'works:check-videos
        {--contest=* : Only these contest ids (any dates)}
        {--team= : Only this team id}';

    protected $description = 'Check again that works\' video links play on the site and keep to the length limit';

    public function handle(VideoLinkChecker $checker): int
    {
        $contests = Contest::withoutGlobalScopes()
            ->when($this->option('contest'), fn ($q, $ids) => $q->whereIn('id', $ids))
            ->when($this->option('team'), fn ($q, $team) => $q->where('team_id', $team))
            ->get()
            ->when(! $this->option('contest'), fn ($all) => $all->filter(
                fn (Contest $c) => $c->submissionsCloseAt()?->isPast() && ! $c->judgingClosesAt()?->isPast()
            ));

        $counts = [];

        foreach ($contests as $contest) {
            Work::withoutGlobalScopes()
                ->where('contest_id', $contest->id)
                ->whereNotNull('video_url')
                ->where('video_url', '!=', '')
                ->orderBy('id')
                ->chunkById(50, function ($works) use ($checker, $contest, &$counts) {
                    foreach ($works as $work) {
                        $check = $checker->recheck($work->video_url, $contest->maxVideoSeconds());
                        $counts[$check->status] = ($counts[$check->status] ?? 0) + 1;

                        Work::withoutGlobalScopes()->whereKey($work->id)->update([
                            'video_status' => $check->status,
                            'video_duration' => $check->duration,
                            'video_checked_at' => now(),
                        ]);

                        if (! $check->accepted()) {
                            $this->warn("Work #{$work->id} (contest {$contest->id}): {$check->status} - {$work->video_url}");
                        }
                    }
                });
        }

        ksort($counts);
        $summary = collect($counts)->map(fn ($n, $status) => "{$status}: {$n}")->implode(', ');
        $this->info('Contests: '.$contests->count().'. Videos: '.($summary ?: 'none').'.');

        return self::SUCCESS;
    }
}
