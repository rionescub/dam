<?php

namespace App\Services\VideoLinks;

use DateInterval;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Checks that a video link will play on the site for everyone (judges, the
 * results page): a public / unlisted, embeddable video on YouTube or Vimeo,
 * or a file shared with "anyone with the link" on Google Drive or Dropbox.
 * Also reads its length for the contest's limit. See PLAN-2027.md 6b.
 *
 * Network problems never block a participant: the link is then accepted as
 * "unverified" and shown to the admin.
 */
class VideoLinkChecker
{
    private const TIMEOUT = 8;

    /** Results are kept briefly, so the form's live check and the submit don't ask twice. */
    private const CACHE_SECONDS = 600;

    public function __construct(private MediaProbe $probe) {}

    public function check(string $url, ?int $limit = null): VideoCheck
    {
        $url = trim($url);

        $check = Cache::remember('video-check:'.sha1($url), self::CACHE_SECONDS, fn () => $this->inspect($url));

        return $check->withLimit($limit);
    }

    /** Check again, ignoring the short cache (daily re-check). */
    public function recheck(string $url, ?int $limit = null): VideoCheck
    {
        Cache::forget('video-check:'.sha1(trim($url)));

        return $this->check($url, $limit);
    }

    private function inspect(string $url): VideoCheck
    {
        if (! preg_match('~^https?://~i', $url)) {
            $url = 'https://'.$url;
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $host = preg_replace('/^(www\.|m\.)/', '', $host);

        try {
            return match (true) {
                in_array($host, ['youtube.com', 'youtu.be', 'music.youtube.com'], true) => $this->youtube($url),
                in_array($host, ['vimeo.com', 'player.vimeo.com'], true) => $this->vimeo($url),
                $host === 'drive.google.com' => $this->drive($url),
                in_array($host, ['dropbox.com', 'dl.dropboxusercontent.com'], true) => $this->dropbox($url),
                default => new VideoCheck(VideoCheck::UNSUPPORTED),
            };
        } catch (ConnectionException) {
            return new VideoCheck(VideoCheck::UNVERIFIED, $this->hostName($host));
        } catch (Throwable $e) {
            report($e);

            return new VideoCheck(VideoCheck::UNVERIFIED, $this->hostName($host));
        }
    }

    private function hostName(string $host): ?string
    {
        return match (true) {
            str_contains($host, 'youtu') => 'youtube',
            str_contains($host, 'vimeo') => 'vimeo',
            str_contains($host, 'google') => 'drive',
            str_contains($host, 'dropbox') => 'dropbox',
            default => null,
        };
    }

    // ---------------------------------------------------------------- YouTube

    public static function youtubeId(string $url): ?string
    {
        return preg_match('~(?:youtube\.com/(?:.*[?&]v=|shorts/|embed/|live/)|youtu\.be/)([A-Za-z0-9_-]{6,})~', $url, $m) ? $m[1] : null;
    }

    private function youtube(string $url): VideoCheck
    {
        $id = self::youtubeId($url);

        if ($id === null) {
            return new VideoCheck(VideoCheck::NOT_FOUND, 'youtube');
        }

        if ($key = config('services.youtube.key')) {
            return $this->youtubeApi($id, $key);
        }

        // oEmbed answers only for videos that can be played on other sites:
        // 401 / 403 = private or embedding turned off, 404 / 400 = no such video.
        $oembed = Http::timeout(self::TIMEOUT)->get('https://www.youtube.com/oembed', [
            'url' => "https://www.youtube.com/watch?v={$id}",
            'format' => 'json',
        ]);

        if (in_array($oembed->status(), [401, 403], true)) {
            return new VideoCheck(VideoCheck::PRIVATE, 'youtube');
        }

        if (in_array($oembed->status(), [400, 404], true)) {
            return new VideoCheck(VideoCheck::NOT_FOUND, 'youtube');
        }

        if (! $oembed->successful()) {
            return new VideoCheck(VideoCheck::UNVERIFIED, 'youtube');
        }

        // Length without an API key: from the watch page. If YouTube doesn't
        // give it (e.g. a consent page), the link is playable but unverified.
        $page = Http::timeout(self::TIMEOUT)
            ->withHeaders(['Accept-Language' => 'en', 'Cookie' => 'CONSENT=YES+; SOCS=CAI'])
            ->get("https://www.youtube.com/watch?v={$id}");

        $duration = preg_match('/"lengthSeconds":"(\d+)"/', $page->body(), $m) ? (int) $m[1] : null;

        return new VideoCheck($duration === null ? VideoCheck::UNVERIFIED : VideoCheck::OK, 'youtube', $duration);
    }

    private function youtubeApi(string $id, string $key): VideoCheck
    {
        $response = Http::timeout(self::TIMEOUT)->get('https://www.googleapis.com/youtube/v3/videos', [
            'part' => 'status,contentDetails',
            'id' => $id,
            'key' => $key,
        ]);

        if (! $response->successful()) {
            return new VideoCheck(VideoCheck::UNVERIFIED, 'youtube');
        }

        $item = $response->json('items.0');

        // Private videos aren't returned at all, like deleted ones
        if ($item === null) {
            return new VideoCheck(VideoCheck::PRIVATE, 'youtube');
        }

        if (($item['status']['privacyStatus'] ?? null) === 'private') {
            return new VideoCheck(VideoCheck::PRIVATE, 'youtube');
        }

        if (($item['status']['embeddable'] ?? true) === false) {
            return new VideoCheck(VideoCheck::NOT_EMBEDDABLE, 'youtube');
        }

        return new VideoCheck(VideoCheck::OK, 'youtube', self::isoSeconds($item['contentDetails']['duration'] ?? null));
    }

    /** "PT1M34S" => 94 */
    public static function isoSeconds(?string $iso): ?int
    {
        if (! $iso) {
            return null;
        }

        try {
            $i = new DateInterval($iso);
        } catch (Throwable) {
            return null;
        }

        return $i->d * 86400 + $i->h * 3600 + $i->i * 60 + $i->s;
    }

    // ------------------------------------------------------------------ Vimeo

    private function vimeo(string $url): VideoCheck
    {
        if (! preg_match('~vimeo\.com/(?:.*?/)?(?:video/)?(\d+)~', $url)) {
            return new VideoCheck(VideoCheck::NOT_FOUND, 'vimeo');
        }

        // 200 with the length; 403 = can't be embedded on other sites;
        // 404 = private or no such video
        $oembed = Http::timeout(self::TIMEOUT)->get('https://vimeo.com/api/oembed.json', ['url' => $url]);

        return match (true) {
            $oembed->successful() => new VideoCheck(
                VideoCheck::OK, 'vimeo', is_numeric($oembed->json('duration')) ? (int) $oembed->json('duration') : null
            ),
            $oembed->status() === 403 => new VideoCheck(VideoCheck::NOT_EMBEDDABLE, 'vimeo'),
            $oembed->status() === 404 => new VideoCheck(VideoCheck::PRIVATE, 'vimeo'),
            default => new VideoCheck(VideoCheck::UNVERIFIED, 'vimeo'),
        };
    }

    // ----------------------------------------------------------- Google Drive

    public static function driveId(string $url): ?string
    {
        if (preg_match('~/file/d/([A-Za-z0-9_-]{10,})~', $url, $m)) {
            return $m[1];
        }

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return isset($query['id']) && preg_match('~^[A-Za-z0-9_-]{10,}$~', $query['id']) ? $query['id'] : null;
    }

    private function drive(string $url): VideoCheck
    {
        if (preg_match('~/folders/~', $url)) {
            return new VideoCheck(VideoCheck::FOLDER, 'drive');
        }

        $id = self::driveId($url);

        if ($id === null) {
            return new VideoCheck(VideoCheck::NOT_FOUND, 'drive');
        }

        if ($key = config('services.google.key')) {
            return $this->driveApi($id, $key);
        }

        // Opened without logging in: a file not shared with "anyone with the
        // link" redirects to the Google login (or answers 401 / 403).
        $page = Http::timeout(self::TIMEOUT)->withoutRedirecting()->get("https://drive.google.com/file/d/{$id}/view");

        if ($this->isGoogleLogin($page) || in_array($page->status(), [401, 403], true)) {
            return new VideoCheck(VideoCheck::PRIVATE, 'drive');
        }

        if ($page->status() === 404) {
            return new VideoCheck(VideoCheck::NOT_FOUND, 'drive');
        }

        if (! $page->successful()) {
            return new VideoCheck(VideoCheck::UNVERIFIED, 'drive');
        }

        return $this->probed('drive', "https://drive.usercontent.google.com/download?id={$id}&export=download&confirm=t");
    }

    private function driveApi(string $id, string $key): VideoCheck
    {
        $response = Http::timeout(self::TIMEOUT)->get("https://www.googleapis.com/drive/v3/files/{$id}", [
            'fields' => 'mimeType,videoMediaMetadata',
            'supportsAllDrives' => 'true',
            'key' => $key,
        ]);

        if (in_array($response->status(), [401, 403, 404], true)) {
            return new VideoCheck(VideoCheck::PRIVATE, 'drive');
        }

        if (! $response->successful()) {
            return new VideoCheck(VideoCheck::UNVERIFIED, 'drive');
        }

        $mime = (string) $response->json('mimeType');

        if ($mime === 'application/vnd.google-apps.folder') {
            return new VideoCheck(VideoCheck::FOLDER, 'drive');
        }

        if (! str_starts_with($mime, 'video/')) {
            return new VideoCheck(VideoCheck::NOT_VIDEO, 'drive');
        }

        $ms = $response->json('videoMediaMetadata.durationMillis');

        // Drive hasn't processed the video yet: playable, length unknown
        return is_numeric($ms)
            ? new VideoCheck(VideoCheck::OK, 'drive', (int) round($ms / 1000))
            : new VideoCheck(VideoCheck::UNVERIFIED, 'drive');
    }

    private function isGoogleLogin(Response $response): bool
    {
        return $response->redirect()
            && str_contains((string) $response->header('Location'), 'accounts.google.com');
    }

    // ---------------------------------------------------------------- Dropbox

    /** The link that serves the file itself (what the site's player uses). */
    public static function dropboxDirect(string $url): string
    {
        $url = preg_replace('~^(https?://)?(www\.)?dropbox\.com~i', 'https://dl.dropboxusercontent.com', $url);
        $url = preg_replace('/([?&])dl=[01](&|$)/', '$1', $url);

        return rtrim($url, '?&');
    }

    private function dropbox(string $url): VideoCheck
    {
        // Folder links: /sh/… and /scl/fo/…
        if (preg_match('~dropbox\.com/(sh|scl/fo)/~i', $url)) {
            return new VideoCheck(VideoCheck::FOLDER, 'dropbox');
        }

        if (! preg_match('~dropbox(usercontent)?\.com/(s|scl/fi)/~i', $url)) {
            return new VideoCheck(VideoCheck::NOT_FOUND, 'dropbox');
        }

        $direct = self::dropboxDirect($url);

        // First byte only: is it a file anyone can download?
        $head = Http::timeout(self::TIMEOUT)->withHeaders(['Range' => 'bytes=0-0'])->get($direct);

        if (in_array($head->status(), [404, 410], true)) {
            return new VideoCheck(VideoCheck::NOT_FOUND, 'dropbox');
        }

        if (in_array($head->status(), [401, 403, 409], true)
            || str_starts_with((string) $head->header('Content-Type'), 'text/html')) {
            return new VideoCheck(VideoCheck::PRIVATE, 'dropbox');
        }

        if (! $head->successful()) {
            return new VideoCheck(VideoCheck::UNVERIFIED, 'dropbox');
        }

        return $this->probed('dropbox', $direct);
    }

    // ----------------------------------------------------------------- ffprobe

    /** A public file: is it a video, and how long? */
    private function probed(string $host, string $fileUrl): VideoCheck
    {
        $media = $this->probe->probe($fileUrl);

        if ($media === null) {
            return new VideoCheck(VideoCheck::UNVERIFIED, $host);
        }

        if (! $media['has_video']) {
            return new VideoCheck(VideoCheck::NOT_VIDEO, $host);
        }

        return new VideoCheck(
            $media['duration'] === null ? VideoCheck::UNVERIFIED : VideoCheck::OK,
            $host,
            $media['duration'],
        );
    }
}
