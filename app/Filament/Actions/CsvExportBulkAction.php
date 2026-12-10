<?php

namespace App\Filament\Actions;

use Filament\Actions\BulkAction;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Selected rows as a CSV file, straight away (Filament's own exporter needs
 * a queue worker, which the server doesn't run). Replaces Nova's ExportAsCsv.
 */
class CsvExportBulkAction extends BulkAction
{
    /** @var array<int, string> */
    protected array $exportColumns = ['id'];

    public static function getDefaultName(): ?string
    {
        return 'exportCsv';
    }

    /** @param  array<int, string>  $columns */
    public function columns(array $columns): static
    {
        $this->exportColumns = $columns;

        return $this;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label('Export to CSV')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->deselectRecordsAfterCompletion()
            ->action(function (Collection $records): StreamedResponse {
                $columns = $this->exportColumns;
                $name = str($records->first()?->getTable() ?? 'export')->append('-', now()->format('Y-m-d'), '.csv');

                return response()->streamDownload(function () use ($records, $columns) {
                    $out = fopen('php://output', 'w');
                    fputcsv($out, $columns);

                    foreach ($records as $record) {
                        fputcsv($out, array_map(fn ($column) => (string) data_get($record, $column), $columns));
                    }

                    fclose($out);
                }, (string) $name, ['Content-Type' => 'text/csv']);
            });
    }
}
