<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Cases\CaseResource;
use App\Models\OrderCase;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * ボード（2026-12-01）。終わっていない案件を段階ごとの列に並べる。
 * 列の中は、止まっている日数の長い順（長く止まっているものほど上）。3日以上は赤。
 */
class Board extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedViewColumns;

    protected static ?string $navigationLabel = 'ボード';

    protected static ?string $title = 'いま何待ちか';

    protected static ?int $navigationSort = 5;

    protected string $view = 'filament.pages.board';

    public function getViewData(): array
    {
        $open = array_keys(array_filter(OrderCase::STAGES, fn ($s) => ! $s[2]));
        $cases = OrderCase::whereIn('stage', $open)->get()->sortByDesc(fn ($c) => $c->idleDays())->groupBy('stage');
        $cols = [];
        foreach ($open as $st) {
            $cols[] = ['stage' => $st, 'label' => OrderCase::STAGES[$st][0], 'waiting' => OrderCase::WAITING[OrderCase::STAGES[$st][1]],
                'w' => OrderCase::STAGES[$st][1], 'cases' => ($cases[$st] ?? collect())->map(fn ($c) => [
                    'url' => CaseResource::getUrl('view', ['record' => $c]), 'title' => $c->title,
                    'who' => $c->customer_company ?: $c->customer_name, 'amount' => $c->amount, 'idle' => $c->idleDays(),
                    'next' => $c->next_action, 'due' => $c->due_on?->format('m/d'), 'waiting' => $c->waiting_on])->values()->all()];
        }
        return ['cols' => $cols];
    }
}
