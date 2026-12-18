<?php

namespace App\Services\VideoLinks;

use Illuminate\Support\Facades\Process;

/**
 * Reads a remote video file's length with ffprobe, without downloading the
 * whole file (ffprobe reads the header with range requests).
 */
class MediaProbe
{
    /**
     * @return array{duration: ?int, has_video: bool}|null null when ffprobe
     *                                                     couldn't read the URL (unreachable, not a media file, ffprobe missing)
     */
    public function probe(string $url): ?array
    {
        $result = Process::timeout(30)->run([
            config('services.video.ffprobe', 'ffprobe'),
            '-v', 'error',
            '-rw_timeout', '15000000', // 15 s, in microseconds
            // Read only over the web, and only video files: a playlist (HLS)
            // or another protocol could send ffprobe to internal addresses
            // or local files
            '-protocol_whitelist', 'https,tls,tcp',
            '-format_whitelist', 'mov,mp4,m4a,3gp,3g2,mj2,matroska,webm,avi,mpeg,mpegts,flv,asf,ogg',
            '-show_entries', 'format=duration:stream=codec_type',
            '-of', 'json',
            $url,
        ]);

        if (! $result->successful()) {
            return null;
        }

        $data = json_decode($result->output(), true);

        if (! is_array($data)) {
            return null;
        }

        $duration = $data['format']['duration'] ?? null;
        $types = array_column($data['streams'] ?? [], 'codec_type');

        return [
            'duration' => is_numeric($duration) ? (int) round((float) $duration) : null,
            'has_video' => in_array('video', $types, true),
        ];
    }
}
