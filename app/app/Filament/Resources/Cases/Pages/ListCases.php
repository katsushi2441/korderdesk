<?php

namespace App\Filament\Resources\Cases\Pages;

use App\Filament\Resources\Cases\CaseResource;
use App\Services\KvcartSync;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListCases extends ListRecords
{
    protected static string $resource = CaseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sync')->label('通販サイトの注文を読む')->icon('heroicon-o-arrow-path')->color('gray')
                ->visible(fn () => config('korderdesk.kvcart_db') !== '')
                ->action(function () {
                    try {
                        $r = KvcartSync::run();
                    } catch (\Throwable $e) {
                        Notification::make()->title('読めませんでした')->body($e->getMessage())->danger()->send();
                        return;
                    }
                    Notification::make()->title('通販サイトの注文を読みました')->body("新しい案件 {$r['new']}・段階が進んだ {$r['advanced']}")->success()->send();
                }),
            CreateAction::make()->label('案件を作る'),
        ];
    }
}
