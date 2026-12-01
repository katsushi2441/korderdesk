<?php

namespace App\Console\Commands;

use App\Services\KvcartSync;
use Illuminate\Console\Command;

/** 通販サイト（kvcart）の注文を案件に取り込む（読むだけ・2026-12-01） */
class SyncKvcart extends Command
{
    protected $signature = 'korderdesk:sync-kvcart {--db= : kvcart の shop.sqlite（既定 KORDERDESK_KVCART_DB）} {--since= : この日以降の注文だけ（YYYY-MM-DD）}';

    protected $description = '通販サイトの注文を案件に取り込み、入金・発注・出荷の印で段階を進める';

    public function handle(): int
    {
        $r = KvcartSync::run($this->option('db'), $this->option('since'));
        $this->info("仕入先 {$r['suppliers']}・新しい案件 {$r['new']}・段階が進んだ {$r['advanced']}・変わらない {$r['same']}");
        return self::SUCCESS;
    }
}
