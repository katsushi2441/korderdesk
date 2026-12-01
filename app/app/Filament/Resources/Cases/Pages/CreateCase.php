<?php

namespace App\Filament\Resources\Cases\Pages;

use App\Filament\Resources\Cases\CaseResource;
use App\Models\OrderCase;
use Filament\Resources\Pages\CreateRecord;

class CreateCase extends CreateRecord
{
    protected static string $resource = CaseResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['waiting_on'] = OrderCase::STAGES[$data['stage'] ?? 'inquiry'][1] ?? 'us';
        $data['last_event_at'] = now();
        return $data;
    }

    protected function afterCreate(): void
    {
        $this->record->addEvent('note', '案件を作った（'.OrderCase::stageLabel($this->record->stage).'）', ['by' => auth()->user()?->name]);
    }

    protected function getRedirectUrl(): string
    {
        return CaseResource::getUrl('view', ['record' => $this->record]);
    }
}
