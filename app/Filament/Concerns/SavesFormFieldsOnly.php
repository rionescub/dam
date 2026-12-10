<?php

namespace App\Filament\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * Create / edit pages save the form's own fields even when the model
 * guards them against mass assignment ($fillable is kept narrow for the
 * API). Only what the form defines (and the page adds) reaches the model,
 * like Nova, which sets each field's attribute directly.
 */
trait SavesFormFieldsOnly
{
    protected function handleRecordCreation(array $data): Model
    {
        $record = new ($this->getModel());
        $record->forceFill($data)->save();

        return $record;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $record->forceFill($data)->save();

        return $record;
    }
}
