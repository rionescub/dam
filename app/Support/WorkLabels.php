<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/** How works' values are shown in the admin (same as Nova's Works list). */
class WorkLabels
{
    public static function category(?string $type): ?string
    {
        return match ($type) {
            null, '' => null,
            'img' => 'Image',
            'video' => 'Video',
            'artwork' => 'Artwork',
            default => ucfirst($type),
        };
    }

    /** Public URL of the work's thumbnail, or of the image itself, or null (PDFs, missing files). */
    public static function thumbnailUrl($work): ?string
    {
        $path = $work?->thumbnail_path ?: $work?->file_path;

        if (! $path || str_ends_with(strtolower($path), '.pdf') || ! Storage::disk('public')->exists($path)) {
            return null;
        }

        return Storage::disk('public')->url($path);
    }

    /** @return array<string, string> video_status => label */
    public static function videoStatuses(): array
    {
        return [
            'ok' => 'Plays',
            'unverified' => 'Not verified',
            'too_long' => 'Too long',
            'private' => 'Private',
            'not_embeddable' => 'Embedding off',
            'not_found' => 'Not found',
            'folder' => 'Folder link',
            'not_video' => 'Not a video',
            'unsupported' => 'Other site',
        ];
    }

    public static function videoColor(?string $status): string
    {
        return match ($status) {
            null => 'gray',
            'ok' => 'success',
            'unverified' => 'warning',
            default => 'danger',
        };
    }
}
