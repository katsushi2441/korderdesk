<?php

namespace App\Filament\Resources\Cases;

use App\Filament\Resources\Cases\Pages;
use App\Filament\Resources\Cases\RelationManagers\EventsRelationManager;
use App\Models\OrderCase;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/** 案件（見積依頼・注文・仕入先への確認）（2026-12-01） */
class CaseResource extends Resource
{
    protected static ?string $model = OrderCase::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxStack;

    protected static ?string $modelLabel = '案件';

    protected static ?string $pluralModelLabel = '案件';

    protected static ?string $navigationLabel = '案件の一覧';

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'cases';

    public static function getNavigationBadge(): ?string
    {
        $n = OrderCase::where('waiting_on', 'us')->count();
        return $n ? (string) $n : null;
    }

    public static function stageOptions(): array
    {
        return array_map(fn ($s) => $s[0], OrderCase::STAGES);
    }

    /** 段階を変える・記録を足す（一覧と詳しく見る画面で共通） */
    public static function moveAction(): Action
    {
        return Action::make('move')->label('段階を変える')->icon('heroicon-o-arrow-right-circle')->color('primary')
            ->schema([
                Select::make('stage')->label('次の段階')->options(self::stageOptions())->required()->default(fn (OrderCase $record) => $record->stage),
                TextInput::make('summary')->label('何をしたか（記録に残す）')->placeholder('見積を送った・仕入先から在庫ありの返事 など'),
                TextInput::make('next_action')->label('次にやること')->default(fn (OrderCase $record) => $record->next_action),
                DatePicker::make('due_on')->label('期日')->default(fn (OrderCase $record) => $record->due_on),
            ])
            ->action(function (OrderCase $record, array $data) {
                $record->forceFill(['next_action' => $data['next_action'] ?: null, 'due_on' => $data['due_on'] ?: null])->save();
                $record->moveTo($data['stage'], (string) ($data['summary'] ?? ''), auth()->user()?->name);
            });
    }

    public static function noteAction(): Action
    {
        return Action::make('note')->label('記録を足す')->icon('heroicon-o-pencil-square')->color('gray')
            ->schema([
                Select::make('type')->label('種類')->options(OrderCase::EVENT_TYPES)->default('note')->required(),
                TextInput::make('summary')->label('ひとこと')->required(),
                Textarea::make('body')->label('本文（メールを貼るなど）')->rows(6),
                TextInput::make('mail_ref')->label('メールの手がかり（フォルダ・UID など）'),
            ])
            ->action(fn (OrderCase $record, array $data) => $record->addEvent($data['type'], $data['summary'],
                ['body' => $data['body'] ?? null, 'mail_ref' => $data['mail_ref'] ?? null, 'by' => auth()->user()?->name]));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('案件')->columns(3)->schema([
                Select::make('kind')->label('種類')->options(OrderCase::KINDS)->default('quote')->required(),
                TextInput::make('title')->label('件名')->required()->columnSpan(2)->placeholder('〇〇工業｜エアレス塗装機 部品の見積'),
                Select::make('stage')->label('段階')->options(self::stageOptions())->default('inquiry')->required()->disabledOn('edit')
                    ->helperText('作ったあとは「段階を変える」で動かす（記録が残る）'),
                Select::make('source')->label('受けた経路')->options(['mail' => 'メール', 'web' => '通販サイト', 'tel' => '電話', 'fax' => 'FAX'])->default('mail'),
                Select::make('supplier_id')->label('仕入先')->relationship('supplier', 'name')->searchable()->preload(),
            ]),
            Section::make('お客様')->columns(3)->schema([
                TextInput::make('customer_company')->label('会社'),
                TextInput::make('customer_name')->label('お名前'),
                TextInput::make('customer_email')->label('メール')->email(),
                Select::make('payment')->label('お支払い')->options(['bank' => '銀行振込', 'card' => 'カード', 'invoice' => '請求書払い']),
                TextInput::make('amount')->label('合計（税込）')->numeric(),
                TextInput::make('store_order_ref')->label('通販サイトの受注番号'),
            ]),
            Section::make('次にやること')->columns(3)->schema([
                TextInput::make('next_action')->label('次にやること')->columnSpan(2),
                DatePicker::make('due_on')->label('期日'),
                TextInput::make('tracking')->label('送り状番号'),
                Textarea::make('memo')->label('メモ')->rows(3)->columnSpanFull(),
            ]),
            Section::make('明細')->schema([
                Repeater::make('lines')->label('')->relationship()->columns(6)->defaultItems(0)->addActionLabel('明細を足す')->schema([
                    TextInput::make('code')->label('品番'),
                    TextInput::make('name')->label('品名')->required()->columnSpan(2),
                    TextInput::make('qty')->label('数量')->numeric()->default(1),
                    TextInput::make('price')->label('売価（税抜）')->numeric(),
                    TextInput::make('cost')->label('仕入れ値（税抜）')->numeric(),
                ]),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(4)->components([
            TextEntry::make('stage')->label('段階')->badge()->formatStateUsing(fn ($state) => OrderCase::stageLabel($state)),
            TextEntry::make('waiting_on')->label('誰待ち')->badge()->formatStateUsing(fn ($state) => OrderCase::WAITING[$state] ?? $state)
                ->color(fn ($state) => ['us' => 'danger', 'customer' => 'info', 'supplier' => 'warning'][$state] ?? 'gray'),
            TextEntry::make('idle')->label('最後の記録から')->state(fn (OrderCase $r) => $r->idleDays() === null ? '—' : $r->idleDays().'日'),
            TextEntry::make('due_on')->label('期日')->date('Y-m-d')->placeholder('—'),
            TextEntry::make('customer')->label('お客様')->state(fn (OrderCase $r) => trim(($r->customer_company ?? '').' '.($r->customer_name ?? '')) ?: '—'),
            TextEntry::make('customer_email')->label('メール')->placeholder('—')->copyable(),
            TextEntry::make('amount')->label('合計（税込）')->numeric()->placeholder('—'),
            TextEntry::make('store_order_ref')->label('受注番号')->placeholder('—'),
            TextEntry::make('next_action')->label('次にやること')->placeholder('—')->columnSpan(2),
            TextEntry::make('supplier.name')->label('仕入先')->placeholder('—'),
            TextEntry::make('tracking')->label('送り状番号')->placeholder('—'),
            TextEntry::make('lines_view')->label('明細')->columnSpanFull()->state(function (OrderCase $r) {
                if ($r->lines->isEmpty()) {
                    return '—';
                }
                $h = '<table style="width:100%;font-size:13px;border-collapse:collapse">';
                foreach ($r->lines as $l) {
                    $h .= '<tr style="border-bottom:1px solid #e5e7eb"><td style="padding:4px 6px">'.e($l->code).'</td><td style="padding:4px 6px">'.e($l->name).'</td><td style="padding:4px 6px;text-align:right">'.$l->qty.'</td><td style="padding:4px 6px;text-align:right">'.($l->price !== null ? number_format($l->price).'円' : '—').'</td></tr>';
                }
                return new HtmlString($h.'</table>');
            }),
            TextEntry::make('memo')->label('メモ')->placeholder('—')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('waiting_on')->label('誰待ち')->badge()->formatStateUsing(fn ($state) => OrderCase::WAITING[$state] ?? $state)
                    ->color(fn ($state) => ['us' => 'danger', 'customer' => 'info', 'supplier' => 'warning'][$state] ?? 'gray'),
                TextColumn::make('stage')->label('段階')->formatStateUsing(fn ($state) => OrderCase::stageLabel($state)),
                TextColumn::make('title')->label('件名')->searchable()->wrap()->weight('bold')
                    ->description(fn (OrderCase $r) => $r->next_action ? '次: '.$r->next_action : null),
                TextColumn::make('customer_company')->label('お客様')->searchable(['customer_company', 'customer_name', 'customer_email'])
                    ->state(fn (OrderCase $r) => $r->customer_company ?: $r->customer_name)->toggleable(),
                TextColumn::make('amount')->label('合計')->numeric()->placeholder('—'),
                TextColumn::make('last_event_at')->label('止まっている')->sortable()
                    ->formatStateUsing(fn ($state, OrderCase $r) => $r->idleDays().'日')
                    ->color(fn (OrderCase $r) => $r->isOpen() && $r->idleDays() >= 3 ? 'danger' : null),
                TextColumn::make('due_on')->label('期日')->date('m/d')->placeholder('—')->sortable(),
                TextColumn::make('store_order_ref')->label('受注番号')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Filter::make('open')->label('終わっていない案件だけ')->default()
                    ->query(fn (Builder $q) => $q->whereNotIn('stage', array_keys(array_filter(OrderCase::STAGES, fn ($s) => $s[2])))),
                SelectFilter::make('waiting_on')->label('誰待ち')->options(OrderCase::WAITING),
                SelectFilter::make('stage')->label('段階')->options(self::stageOptions()),
                SelectFilter::make('kind')->label('種類')->options(OrderCase::KINDS),
            ])
            ->defaultSort('last_event_at', 'asc')
            ->recordActions([self::moveAction(), ViewAction::make()->label('記録'), EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [EventsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCases::route('/'),
            'create' => Pages\CreateCase::route('/create'),
            'view' => Pages\ViewCase::route('/{record}'),
            'edit' => Pages\EditCase::route('/{record}/edit'),
        ];
    }
}
