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
        // 段階を変える・記録を足すのあとは開き直す（下の「記録」の表に、足した行がすぐ出るように）
        $reload = fn () => $this->redirect(CaseResource::getUrl('view', ['record' => $this->record]), navigate: false);
        return [CaseResource::moveAction()->after($reload), CaseResource::noteAction()->after($reload), EditAction::make()];
    }
}
