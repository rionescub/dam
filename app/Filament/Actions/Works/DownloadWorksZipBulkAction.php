<?php

namespace App\Filament\Actions\Works;

use App\Models\Work;
use App\Services\WorksZipExporter;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;

/**
 * The selected works' images in a ZIP, with the Excel sheet of their data
 * (#25). Built straight away: there is no queue worker on the server.
 */
class DownloadWorksZipBulkAction extends BulkAction
{
    public static function getDefaultName(): ?string
    {
        return 'downloadZip';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label('Download as ZIP')
            ->icon(Heroicon::OutlinedArchiveBox)
            ->visible(fn () => auth()->user()?->is_organizer())
            ->modalDescription(fn (Collection $records) => "Download the images of {$records->count()} works with a works.xlsx of their data? Large contests take up to a few minutes: keep this page open.")
            ->modalSubmitActionLabel('Download')
            ->deselectRecordsAfterCompletion()
            ->action(function (Collection $records) {
                @set_time_limit(300);

                $works = Work::with(['details', 'contest', 'user'])->whereKey($records->modelKeys())->orderBy('id')->get();

                if ($works->isEmpty()) {
                    Notification::make()->title('No works to download')->warning()->send();

                    return null;
                }

                $name = app(WorksZipExporter::class)->build($works, auth()->user());

                return response()->download(WorksZipExporter::directory().'/'.$name)->deleteFileAfterSend();
            });
    }
}
