<?php

namespace App\Services\VideoLinks;

/**
 * The result of checking a video link: whether it will play on the site for
 * everyone, how long it is, and what to tell the participant if it won't.
 */
final class VideoCheck
{
    public const OK = 'ok';

    /** The host couldn't be reached or didn't say: accepted, flagged for the admin. */
    public const UNVERIFIED = 'unverified';

    public const TOO_LONG = 'too_long';

    public const PRIVATE = 'private';

    public const NOT_EMBEDDABLE = 'not_embeddable';

    public const NOT_FOUND = 'not_found';

    public const FOLDER = 'folder';

    public const NOT_VIDEO = 'not_video';

    public const UNSUPPORTED = 'unsupported';

    /** Statuses a submission is accepted with. */
    public const ACCEPTED = [self::OK, self::UNVERIFIED];

    public function __construct(
        public readonly string $status,
        public readonly ?string $host = null,
        public readonly ?int $duration = null,
        public readonly ?int $limit = null,
    ) {}

    public function accepted(): bool
    {
        return in_array($this->status, self::ACCEPTED, true);
    }

    /** The same check with the length limit applied. */
    public function withLimit(?int $limit): self
    {
        $status = $this->status;

        if ($status === self::OK && $limit && $this->duration !== null && $this->duration > $limit) {
            $status = self::TOO_LONG;
        }

        return new self($status, $this->host, $this->duration, $limit);
    }

    /** What to tell the participant, in plain words with how to fix it (null when accepted). */
    public function message(): ?string
    {
        if ($this->accepted()) {
            return null;
        }

        $host = $this->host ?? 'other';
        $keys = ["video.{$this->status}_{$host}", "video.{$this->status}"];

        foreach ($keys as $key) {
            if (trans()->has($key)) {
                return __($key, [
                    'duration' => self::clock($this->duration),
                    'limit' => self::clock($this->limit),
                ]);
            }
        }

        return __('video.unsupported');
    }

    /** 94 => "1:34" */
    public static function clock(?int $seconds): string
    {
        return $seconds === null ? '' : sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
    }

    public function toArray(): array
    {
        return [
            'status' => $this->status,
            'accepted' => $this->accepted(),
            'host' => $this->host,
            'duration' => $this->duration,
            'limit' => $this->limit,
            'message' => $this->message(),
        ];
    }
}
