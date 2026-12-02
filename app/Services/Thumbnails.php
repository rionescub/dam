<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Small JPEG copies of uploaded images (public disk), for lists: the rate page
 * and Nova show these instead of the full photos, which are often several MB.
 */
class Thumbnails
{
    public const MAX_SIZE = 600;

    public const QUALITY = 80;

    /**
     * Make the thumbnail of $path and return its path, or null when the file
     * isn't an image GD can read (PDFs, missing files): lists then show the original.
     */
    public function make(?string $path): ?string
    {
        $disk = Storage::disk('public');

        if (! $path || ! $disk->exists($path) || ! function_exists('imagecreatefromstring')) {
            return null;
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        if (! in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
            return null;
        }

        try {
            $source = @imagecreatefromstring($disk->get($path));

            if ($source === false) {
                return null;
            }

            $source = $this->orient($source, $disk->path($path), $extension);
            [$width, $height] = [imagesx($source), imagesy($source)];
            $scale = min(1, self::MAX_SIZE / max($width, $height));
            [$newWidth, $newHeight] = [max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale))];

            $thumb = imagecreatetruecolor($newWidth, $newHeight);
            // Transparent PNGs get a white background, not black
            imagefill($thumb, 0, 0, imagecolorallocate($thumb, 255, 255, 255));
            imagecopyresampled($thumb, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

            ob_start();
            imagejpeg($thumb, null, self::QUALITY);
            $jpeg = ob_get_clean();

            imagedestroy($source);
            imagedestroy($thumb);

            $thumbPath = self::pathFor($path);
            $disk->put($thumbPath, $jpeg);

            return $thumbPath;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /** works/27/abc.png → works/27/thumbs/abc.jpg */
    public static function pathFor(string $path): string
    {
        $directory = pathinfo($path, PATHINFO_DIRNAME);

        return ($directory === '.' ? '' : $directory.'/').'thumbs/'.pathinfo($path, PATHINFO_FILENAME).'.jpg';
    }

    /** Phone photos are stored sideways with an EXIF orientation: turn them upright. */
    protected function orient($image, string $file, string $extension)
    {
        if (! in_array($extension, ['jpg', 'jpeg'], true) || ! function_exists('exif_read_data')) {
            return $image;
        }

        $orientation = (@exif_read_data($file) ?: [])['Orientation'] ?? 1;

        return match ((int) $orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };
    }
}
