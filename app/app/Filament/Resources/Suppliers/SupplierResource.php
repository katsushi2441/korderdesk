<?php

namespace App\Filament\Resources\Suppliers;

use App\Filament\Resources\Suppliers\Pages;
use App\Models\Supplier;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** 仕入先（2026-12-01） */
class SupplierResource extends Resource
{
    protected static ?string $model = Supplier::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static ?string $modelLabel = '仕入先';

    protected static ?string $pluralModelLabel = '仕入先';

    protected static ?string $navigationLabel = '仕入先';

    protected static ?int $navigationSort = 40;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            TextInput::make('code')->label('記号')->required()->unique(ignoreRecord: true)->helperText('型番の頭の記号（SWA など）'),
            TextInput::make('name')->label('会社名')->required(),
            TextInput::make('contact')->label('担当'),
            TextInput::make('email')->label('メール')->email(),
            TextInput::make('cc')->label('CC'),
            TextInput::make('tel')->label('電話'),
            Textarea::make('note')->label('メモ（送料・締め・発注の決まりなど）')->rows(3)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label('記号')->badge()->searchable(),
                TextColumn::make('name')->label('会社名')->weight('bold')->searchable(),
                TextColumn::make('contact')->label('担当')->placeholder('—'),
                TextColumn::make('email')->label('メール')->placeholder('—')->copyable(),
                TextColumn::make('cases_count')->label('案件')->counts('cases'),
            ])
            ->defaultSort('code')
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSuppliers::route('/'),
            'create' => Pages\CreateSupplier::route('/create'),
            'edit' => Pages\EditSupplier::route('/{record}/edit'),
        ];
    }
}
