<?php

namespace App\Support;

use App\Models\Diploma;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * A diploma as a PDF download, built in memory. (It used to be written to the
 * public disk first, where it was reachable under /storage/ until deleted.)
 */
class DiplomaPdf
{
    public static function download(Diploma $diploma): Response
    {
        $diploma->loadMissing('user', 'work', 'contest', 'work.details');

        // DomPDF caches custom fonts (Crimson Text) here and fails if it is missing
        File::ensureDirectoryExists(config('dompdf.options.font_cache'));

        $pdf = Pdf::loadView('pdf.diploma', compact('diploma'))
            ->setPaper('a4', 'landscape')
            ->setOption('defaultFont', 'DejaVu Sans')
            ->setOption('isFontSubsettingEnabled', true)
            ->setOption('isRemoteEnabled', true)
            ->setOption('encoding', 'UTF-8');

        return $pdf->download(self::fileName($diploma));
    }

    /** diploma_{id}_{contest}_{participant}.pdf, as before. */
    public static function fileName(Diploma $diploma): string
    {
        $part = fn (?string $text) => str_replace(' ', '_', (string) $text);

        return Str::ascii("diploma_{$diploma->id}_{$part($diploma->work->contest->name)}_{$part($diploma->work->details->full_name)}.pdf");
    }
}
