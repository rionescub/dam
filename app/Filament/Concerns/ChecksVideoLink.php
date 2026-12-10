<?php

namespace App\Filament\Concerns;

use App\Models\Contest;
use App\Services\VideoLinks\VideoLinkChecker;

/**
 * An admin who changes a work's video link gets it checked like a
 * participant's (6b), without being blocked: the Video badge shows the
 * result.
 */
trait ChecksVideoLink
{
    protected function withVideoCheck(array $data, ?string $previousUrl = null): array
    {
        $url = $data['video_url'] ?? null;

        if (! filled($url)) {
            return $data + ['video_status' => null, 'video_duration' => null, 'video_checked_at' => null];
        }

        if ($url === $previousUrl) {
            return $data;
        }

        $contest = Contest::withoutGlobalScopes()->find($data['contest_id'] ?? null);
        $check = app(VideoLinkChecker::class)->check($url, $contest?->maxVideoSeconds());

        return $data + [
            'video_status' => $check->status,
            'video_duration' => $check->duration,
            'video_checked_at' => now(),
        ];
    }
}
