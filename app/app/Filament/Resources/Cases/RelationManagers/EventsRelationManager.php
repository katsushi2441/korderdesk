<?php

namespace App\Filament\Resources\Cases\RelationManagers;

use App\Models\CaseEvent;
use App\Models\OrderCase;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** 案件の記録（新しい順） */
class EventsRelationManager extends RelationManager
{
    protected static string $relationship = 'events';

    protected static ?string $title = '記録';

    public function isReadOnly(): bool { return true; }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('at')->label('日時')->dateTime('Y-m-d H:i'),
                TextColumn::make('type')->label('種類')->badge()->formatStateUsing(fn ($state) => OrderCase::EVENT_TYPES[$state] ?? $state),
                TextColumn::make('summary')->label('内容')->wrap()
                    ->description(fn (CaseEvent $r) => $r->body ? mb_strimwidth($r->body, 0, 300, '…') : null),
                TextColumn::make('by')->label('だれ')->placeholder('—'),
            ])
            ->defaultSort('at', 'desc')
            ->paginated([25, 50, 100]);
    }
}
