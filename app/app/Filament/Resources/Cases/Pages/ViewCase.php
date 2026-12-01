<?php

namespace App\Filament\Resources\Cases\Pages;

use App\Filament\Resources\Cases\CaseResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewCase extends ViewRecord
{
    protected static string $resource = CaseResource::class;

    public function getTitle(): string { return $this->record->title; }

    protected function getHeaderActions(): array
    {
        return [CaseResource::moveAction(), CaseResource::noteAction(), EditAction::make()];
    }
}
