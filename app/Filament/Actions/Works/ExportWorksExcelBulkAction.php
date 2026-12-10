<?php

namespace App\Filament\Actions\Works;

use App\Models\Work;
use App\Services\WorksSpreadsheet;
use App\Services\WorksZipExporter;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;

/** The selected works as one .xlsx, one field per column (#43). Organizers and up. */
class ExportWorksExcelBulkAction extends BulkAction
{
    public static function getDefaultName(): ?string
    {
        return 'exportExcel';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label('Export to Excel')
            ->icon(Heroicon::OutlinedTableCells)
            ->visible(fn () => auth()->user()?->is_organizer())
            ->deselectRecordsAfterCompletion()
            ->action(function (Collection $records) {
                @set_time_limit(300);

                // Re-read through the team scope, so only works this user may see go in
                $works = Work::with(['details', 'contest', 'user'])->whereKey($records->modelKeys())->get();

                if ($works->isEmpty()) {
                    Notification::make()->title('No works to export')->warning()->send();

                    return null;
                }

                $name = app(WorksSpreadsheet::class)->build($works, auth()->user());

                return response()->download(WorksZipExporter::directory().'/'.$name)->deleteFileAfterSend();
            });
    }
}
