<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\Board;
use App\Filament\Resources\Cases\CaseResource;
use App\Models\OrderCase;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** ダッシュボードの数字: 誰待ちごとの案件の数と、3日以上止まっている案件（2026-12-01） */
class DeskStats extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        $open = OrderCase::whereNotIn('stage', array_keys(array_filter(OrderCase::STAGES, fn ($s) => $s[2])))->get();
        $by = $open->groupBy('waiting_on');
        $url = fn ($w) => CaseResource::getUrl('index', ['filters' => ['waiting_on' => ['value' => $w]]]);
        return [
            Stat::make('当社待ち', (string) count($by['us'] ?? []))->description('こちらが返事・見積・発注・連絡をする')->color('danger')->url($url('us')),
            Stat::make('お客様待ち', (string) count($by['customer'] ?? []))->description('見積の返事・入金を待っている')->color('info')->url($url('customer')),
            Stat::make('仕入先待ち', (string) count($by['supplier'] ?? []))->description('在庫・価格の返事・出荷を待っている')->color('warning')->url($url('supplier')),
            Stat::make('3日以上止まっている', (string) $open->filter(fn ($c) => $c->idleDays() >= 3)->count())->description('ボードで赤い案件')->url(Board::getUrl()),
        ];
    }
}
