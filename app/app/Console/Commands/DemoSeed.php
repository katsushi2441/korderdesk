<?php

namespace App\Console\Commands;

use App\Mcp\Server;
use App\Models\CaseEvent;
use App\Models\CaseLine;
use App\Models\McpLog;
use App\Models\OrderCase;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * 見本のデータを作る（2026-12-01）。架空の会社「くらげ商事」（工具・消耗品の卸）の案件・仕入先・記録を入れる。
 * お客様・仕入先・金額・送り状番号はすべて作りもの（メールは example.com）。本番や通販サイトのデータは使わない。
 * 買った方が試すときにも、公開デモ（毎時 --fresh で元に戻す）にも使う。
 * 記録の日時は「動かした日」から数えるので、いつ作り直しても「止まっている日数」が同じ形になる。
 *   php artisan korderdesk:demo-seed          … 案件が1件も無いときだけ見本を入れる
 *   php artisan korderdesk:demo-seed --fresh  … 案件・記録・仕入先・AIの操作記録を消してから入れ直す（デモの初期化）
 */
class DemoSeed extends Command
{
    protected $signature = 'korderdesk:demo-seed {--fresh : 案件・記録・仕入先・AIの操作記録を消してから入れ直す}';

    protected $description = '架空の会社「くらげ商事」の案件・仕入先・記録の見本を入れる';

    public function handle(): int
    {
        if ($this->option('fresh')) {
            DB::transaction(function () {
                McpLog::query()->delete();
                CaseEvent::query()->delete();
                CaseLine::query()->delete();
                OrderCase::query()->delete();
                Supplier::query()->delete();
            });
        } elseif (OrderCase::query()->exists()) {
            $this->error('案件がすでにあります。見本と混ざらないように止めました（消して入れ直すなら --fresh）。');
            return self::FAILURE;
        }
        $sup = $this->suppliers();
        $n = 0;
        foreach ($this->cases() as $c) {
            $this->makeCase($c, $sup);
            $n++;
        }
        $this->sampleAi();
        $this->demoUser();
        $this->line(json_encode(['cases' => OrderCase::count(), 'seeded' => $n, 'suppliers' => count($sup), 'events' => CaseEvent::count(), 'mcp_logs' => McpLog::count()], JSON_UNESCAPED_UNICODE));
        return self::SUCCESS;
    }

    /** 仕入先（架空） */
    private function suppliers(): array
    {
        $rows = [
            ['AOB', '（架空）青葉ツール', '山本', 'order@aoba-tool.example.com', '電動工具・作業工具。在庫の返事は当日中。'],
            ['SRH', '（架空）白浜セーフティ', '中村', 'eigyo@shirahama-safety.example.com', '安全靴・ヘルメット・安全帯。サイズ違いは取り寄せ。'],
            ['HKT', '（架空）北斗計測', '小林', 'sales@hokuto-keisoku.example.com', '測定器。校正証明書つきは納期が1週間のびる。'],
            ['MNK', '（架空）南風パック', '加藤', 'info@minami-pack.example.com', '梱包資材。ケース単位の出荷。'],
        ];
        $out = [];
        foreach ($rows as [$code, $name, $contact, $email, $note]) {
            $out[$code] = Supplier::create(['code' => $code, 'name' => $name, 'contact' => $contact, 'email' => $email, 'tel' => '000-0000-0000', 'note' => $note]);
        }
        return $out;
    }

    /**
     * 案件の見本。steps は [何日前, 時:分, 種類, ひとこと, 次の段階 or null]。
     * 種類 stage の行で段階が変わる。最後の行の日が「最後の記録の日」になる。
     */
    private function cases(): array
    {
        return [
            // ── 当社待ち ──
            ['kind' => 'quote', 'title' => '若草建設｜フルハーネス安全帯 10本の見積', 'co' => '（架空）若草建設', 'name' => '佐藤', 'mail' => 'sato@wakakusa.example.com', 'src' => 'mail', 'sup' => 'SRH',
                'lines' => [['SRH-H100', 'フルハーネス安全帯 Mサイズ', 10, 24800, 18100]], 'next' => '白浜セーフティに在庫と納期を聞く', 'due' => 1,
                'steps' => [[4, '09:12', 'mail_in', '見積依頼のメールが届いた（10本・来週中に欲しい）', null]]],
            ['kind' => 'quote', 'title' => '朝凪設備｜デジタルノギス 5本の見積', 'co' => '（架空）朝凪設備', 'name' => '鈴木', 'mail' => 'suzuki@asanagi.example.com', 'src' => 'mail', 'sup' => 'HKT',
                'lines' => [['HKT-150D', 'デジタルノギス 150mm', 5, 6800, 4900]], 'next' => '見積を作って送る', 'due' => 2,
                'steps' => [[0, '08:40', 'mail_in', '見積依頼のメールが届いた', null]]],
            ['kind' => 'order', 'title' => '月見工務店｜インパクトドライバー 2台', 'co' => '（架空）月見工務店', 'name' => '高橋', 'mail' => 'takahashi@tsukimi.example.com', 'src' => 'web', 'ref' => 'D-1042', 'pay' => 'card', 'sup' => 'AOB',
                'lines' => [['AOB-ID18', 'インパクトドライバー 18V', 2, 32000, 23500]], 'next' => '青葉ツールに発注する', 'start' => 'ordered',
                'steps' => [[1, '21:05', 'web', '通販サイトで注文（カード払い）', null]]],
            ['kind' => 'order', 'title' => '湊電機｜切断砥石 100枚', 'co' => '（架空）湊電機', 'name' => '田中', 'mail' => 'tanaka@minato-denki.example.com', 'src' => 'mail', 'pay' => 'invoice', 'sup' => 'AOB',
                'lines' => [['AOB-C100', '切断砥石 100mm 10枚入', 10, 1900, 1300]], 'next' => 'お客様に送り状番号を連絡する', 'start' => 'ordered', 'tracking' => '0000-1111-2222',
                'steps' => [[3, '10:20', 'mail_in', '注文のメールが届いた（請求書払い）', null], [3, '11:02', 'stage', '青葉ツールに発注した', 'po_sent'],
                    [0, '13:30', 'stage', '青葉ツールから出荷の連絡（送り状番号つき）', 'ship_notice']]],
            // ── 仕入先待ち ──
            ['kind' => 'quote', 'title' => '桜木製作所｜トルクレンチ 3本の見積', 'co' => '（架空）桜木製作所', 'name' => '伊藤', 'mail' => 'ito@sakuragi.example.com', 'src' => 'mail', 'sup' => 'AOB',
                'lines' => [['AOB-TW12', 'トルクレンチ 1/2', 3, 14500, 10600]], 'next' => '返事が無いので青葉ツールに電話する', 'due' => -1,
                'steps' => [[6, '14:10', 'mail_in', '見積依頼のメールが届いた', null], [5, '09:30', 'stage', '青葉ツールに在庫・納期を確認するメールを送った', 'checking']]],
            ['kind' => 'quote', 'title' => '緑丘電機｜レーザー距離計 2台の見積', 'co' => '（架空）緑丘電機', 'name' => '渡辺', 'mail' => 'watanabe@midorioka.example.com', 'src' => 'tel', 'sup' => 'HKT',
                'lines' => [['HKT-LD50', 'レーザー距離計 50m', 2, 12800, 9300]], 'next' => '北斗計測の返事を待つ', 'due' => 2,
                'steps' => [[2, '16:45', 'note', '電話で見積依頼（校正証明書が要るか確認する）', null], [1, '10:05', 'stage', '北斗計測に在庫と校正証明書の有無を確認', 'checking']]],
            ['kind' => 'order', 'title' => '松風建設｜安全靴 12足', 'co' => '（架空）松風建設', 'name' => '山田', 'mail' => 'yamada@matsukaze.example.com', 'src' => 'mail', 'pay' => 'bank', 'sup' => 'SRH',
                'lines' => [['SRH-S26', '安全靴 26cm', 8, 6800, 4900], ['SRH-S27', '安全靴 27cm', 4, 6800, 4900]], 'next' => '出荷の連絡を待つ（納期 3日後）', 'due' => 3, 'start' => 'ordered',
                'steps' => [[6, '09:00', 'mail_in', '注文のメールが届いた', null], [6, '09:40', 'stage', 'お振込先のご案内を送った', 'awaiting_payment'],
                    [3, '11:15', 'payment', '入金を確認した', null], [2, '10:00', 'stage', '白浜セーフティに発注した', 'po_sent']]],
            ['kind' => 'order', 'title' => '虹ヶ丘設備｜マイクロメーター 2本', 'co' => '（架空）虹ヶ丘設備', 'name' => '中島', 'mail' => 'nakajima@nijigaoka.example.com', 'src' => 'fax', 'pay' => 'invoice', 'sup' => 'HKT',
                'lines' => [['HKT-M25', 'マイクロメーター 0-25mm', 2, 9800, 7100]], 'next' => '北斗計測に出荷日を聞く', 'due' => 0, 'start' => 'ordered',
                'steps' => [[5, '15:20', 'note', 'FAX で注文（請求書払い）', null], [4, '09:10', 'stage', '北斗計測に発注した', 'po_sent']]],
            ['kind' => 'supplier', 'title' => '南風パック｜エアキャップの価格改定の確認', 'co' => null, 'name' => null, 'mail' => null, 'src' => 'mail', 'sup' => 'MNK',
                'lines' => [['MNK-AC12', 'エアキャップ ロール 1200mm', 1, null, null]], 'next' => '新しい仕切りが来たら見積に使う', 'start' => 'checking',
                'steps' => [[2, '13:00', 'mail_out', '来月からの価格を問い合わせた', null]]],
            // ── お客様待ち ──
            ['kind' => 'quote', 'title' => '北斗運輸｜ストレッチフィルム 30本の見積', 'co' => '（架空）北斗運輸', 'name' => '小川', 'mail' => 'ogawa@hokuto-unyu.example.com', 'src' => 'mail', 'sup' => 'MNK',
                'lines' => [['MNK-SF500', 'ストレッチフィルム 500mm', 30, 1650, 1150]], 'next' => '返事が無ければ電話する', 'due' => 0,
                'steps' => [[8, '10:30', 'mail_in', '見積依頼のメールが届いた', null], [7, '15:00', 'stage', '南風パックに在庫を確認', 'checking'],
                    [6, '11:20', 'stage', '見積を送った（納期 3営業日）', 'quoted']]],
            ['kind' => 'quote', 'title' => '星野精工｜ヘルメット 40個の見積', 'co' => '（架空）星野精工', 'name' => '加藤', 'mail' => 'kato@hoshino-seiko.example.com', 'src' => 'mail', 'sup' => 'SRH',
                'lines' => [['SRH-HM01', 'ヘルメット 通気孔付き', 40, 3400, 2400]], 'next' => '返事を待つ（来週の月曜に確認）', 'due' => 5,
                'steps' => [[3, '09:50', 'mail_in', '見積依頼のメールが届いた（名入れの有無も）', null], [2, '14:30', 'stage', '見積を送った（名入れは別に見積）', 'quoted']]],
            ['kind' => 'order', 'title' => '春日商会｜段ボール 100サイズ 10束', 'co' => '（架空）春日商会', 'name' => '吉田', 'mail' => 'yoshida@kasuga.example.com', 'src' => 'web', 'ref' => 'D-1039', 'pay' => 'bank', 'sup' => 'MNK',
                'lines' => [['MNK-DB100', '段ボール 100サイズ 20枚', 10, 2800, 1950]], 'next' => '入金が無ければ確認のメールを送る', 'due' => 1, 'start' => 'ordered',
                'steps' => [[4, '19:40', 'web', '通販サイトで注文（銀行振込）', null], [3, '09:15', 'stage', 'お振込先のご案内を送った', 'awaiting_payment']]],
            ['kind' => 'order', 'title' => '大空工業｜防じんマスク 20箱', 'co' => '（架空）大空工業', 'name' => '松本', 'mail' => 'matsumoto@ozora.example.com', 'src' => 'mail', 'pay' => 'bank', 'sup' => 'SRH',
                'lines' => [['SRH-DM10', '防じんマスク 10枚入', 20, 2600, 1800]], 'next' => '入金を待つ', 'due' => 4, 'start' => 'ordered',
                'steps' => [[0, '10:10', 'mail_in', '見積どおりで注文するとメール', null], [0, '10:45', 'stage', 'お振込先のご案内を送った', 'awaiting_payment']]],
            // ── 終わった案件 ──
            ['kind' => 'order', 'title' => '青葉製作所｜ドリル刃セット 6組', 'co' => '（架空）青葉製作所', 'name' => '井上', 'mail' => 'inoue@aoba-ss.example.com', 'src' => 'web', 'ref' => 'D-1031', 'pay' => 'card', 'sup' => 'AOB',
                'lines' => [['AOB-DB13', 'ドリル刃セット 13本', 6, 3800, 2700]], 'start' => 'ordered', 'tracking' => '0000-3333-4444',
                'steps' => [[12, '11:00', 'web', '通販サイトで注文（カード払い）', null], [12, '13:00', 'stage', '青葉ツールに発注した', 'po_sent'],
                    [10, '16:20', 'stage', '出荷の連絡を受けた', 'ship_notice'], [10, '16:40', 'stage', 'お客様に送り状番号を連絡した', 'shipped']]],
            ['kind' => 'quote', 'title' => '白浜工業｜水平器 4本', 'co' => '（架空）白浜工業', 'name' => '木村', 'mail' => 'kimura@shirahama-k.example.com', 'src' => 'mail', 'pay' => 'invoice', 'sup' => 'HKT',
                'lines' => [['HKT-LV45', '水平器 450mm', 4, 3600, 2500]], 'tracking' => '0000-5555-6666',
                'steps' => [[15, '09:30', 'mail_in', '見積依頼のメールが届いた', null], [14, '10:00', 'stage', '見積を送った', 'quoted'], [13, '15:10', 'stage', '注文の返事が届いた', 'ordered'],
                    [13, '15:30', 'stage', '北斗計測に発注した', 'po_sent'], [11, '11:00', 'stage', '出荷の連絡を受けた', 'ship_notice'], [11, '11:20', 'stage', 'お客様に送り状番号を連絡した', 'shipped']]],
            ['kind' => 'quote', 'title' => '若草工務店｜耐切創手袋 50双の見積', 'co' => '（架空）若草工務店', 'name' => '林', 'mail' => 'hayashi@wakakusa-k.example.com', 'src' => 'mail', 'sup' => 'SRH',
                'lines' => [['SRH-GC1', '耐切創手袋', 50, 1200, 850]],
                'steps' => [[20, '10:00', 'mail_in', '見積依頼のメールが届いた', null], [19, '14:00', 'stage', '見積を送った', 'quoted'], [14, '09:20', 'stage', '今回は見送るとの返事（社内で手配）', 'lost']]],
            ['kind' => 'order', 'title' => '南風精工｜パーツクリーナー 24本', 'co' => '（架空）南風精工', 'name' => '清水', 'mail' => 'shimizu@minami-seiko.example.com', 'src' => 'web', 'ref' => 'D-1035', 'pay' => 'bank', 'sup' => 'AOB',
                'lines' => [['AOB-PC840', 'パーツクリーナー 840ml', 24, 580, 400]], 'start' => 'ordered',
                'steps' => [[9, '20:10', 'web', '通販サイトで注文（銀行振込）', null], [9, '21:00', 'stage', 'お振込先のご案内を送った', 'awaiting_payment'], [7, '10:30', 'stage', 'お客様からキャンセルの連絡', 'cancelled']]],
        ];
    }

    private function at(int $daysAgo, string $hm): Carbon
    {
        [$h, $m] = array_map('intval', explode(':', $hm));
        $t = now()->subDays($daysAgo)->setTime($h, $m);
        return $t->gt(now()) ? now()->subMinutes(5 + $daysAgo) : $t;   // 今日の行は今より前に
    }

    private function makeCase(array $d, array $sup): void
    {
        $s = $sup[$d['sup']] ?? null;
        $start = $d['start'] ?? ($d['kind'] === 'supplier' ? 'checking' : 'inquiry');
        $first = $this->at($d['steps'][0][0], $d['steps'][0][1]);
        $c = OrderCase::create(['kind' => $d['kind'], 'title' => $d['title'], 'stage' => $start, 'waiting_on' => OrderCase::STAGES[$start][1],
            'customer_company' => $d['co'], 'customer_name' => $d['name'], 'customer_email' => $d['mail'], 'source' => $d['src'],
            'store_order_ref' => $d['ref'] ?? null, 'supplier_id' => $s?->id, 'payment' => $d['pay'] ?? null, 'next_action' => $d['next'] ?? null,
            'due_on' => isset($d['due']) ? now()->addDays($d['due'])->toDateString() : null, 'tracking' => $d['tracking'] ?? null]);
        $c->forceFill(['created_at' => $first, 'updated_at' => $first])->saveQuietly();
        foreach ($d['lines'] as [$code, $name, $qty, $price, $cost]) {
            CaseLine::create(['case_id' => $c->id, 'code' => $code, 'name' => $name, 'qty' => $qty, 'price' => $price, 'cost' => $cost, 'supplier_id' => $s?->id]);
        }
        $stage = $start; $last = $first; $closed = null;
        foreach ($d['steps'] as [$days, $hm, $type, $summary, $to]) {
            $t = $this->at($days, $hm);
            CaseEvent::create(['case_id' => $c->id, 'at' => $t, 'type' => $type, 'summary' => $summary, 'by' => $type === 'web' ? '通販サイト' : '佐藤（見本）',
                'from_stage' => $to ? $stage : null, 'to_stage' => $to]);
            if ($to) {
                $stage = $to;
                if (OrderCase::STAGES[$to][2]) {
                    $closed = $t;
                }
            }
            $last = $t;
        }
        $c->load('lines');
        $c->forceFill(['stage' => $stage, 'waiting_on' => OrderCase::STAGES[$stage][1], 'last_event_at' => $last, 'closed_at' => $closed,
            'result' => $closed ? ['shipped' => 'won', 'lost' => 'lost', 'cancelled' => 'cancelled'][$stage] : null,
            'amount' => $c->linesTotal(), 'updated_at' => $last])->saveQuietly();
    }

    /** AI（見本）が MCP で、届いたメールを処理した流れ。AIの操作記録に残る */
    private function sampleAi(): void
    {
        $client = 'Claude（見本）';
        $call = fn (int $id, string $tool, array $args) => Server::handle(['jsonrpc' => '2.0', 'id' => $id, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $args]], $client);
        // 1) 新しい見積依頼のメール → 進行中の案件が無いのを確かめて、案件を作る
        $call(1, 'list_cases', ['q' => '白浜運輸']);
        $call(2, 'create_case', ['kind' => 'quote', 'title' => '白浜運輸｜PPバンド 20巻の見積', 'customer_company' => '（架空）白浜運輸', 'customer_name' => '森',
            'customer_email' => 'mori@shirahama-unyu.example.com', 'supplier_code' => 'MNK', 'lines' => [['code' => 'MNK-PP15', 'name' => 'PPバンド 15mm 1巻', 'qty' => 20]],
            'next_action' => '南風パックに在庫を聞く', 'summary' => '見積依頼のメールが届いた（20巻・今月中）', 'mail_ref' => 'INBOX 見本']);
        // 2) 仕入先から在庫ありの返事 → 記録を足して、見積を送った段階へ
        $id = OrderCase::where('title', 'like', '緑丘電機%')->value('id');
        if ($id) {
            $call(3, 'get_case', ['case_id' => $id]);
            $call(4, 'add_event', ['case_id' => $id, 'type' => 'mail_in', 'summary' => '北斗計測から在庫ありの返事（校正証明書つき・3営業日）', 'mail_ref' => 'INBOX 見本']);
            $call(5, 'move_case', ['case_id' => $id, 'stage' => 'quoted', 'summary' => '見積を送った（校正証明書つき）', 'next_action' => '返事を待つ', 'due_on' => now()->addDays(4)->toDateString()]);
        }
    }

    private function demoUser(): void
    {
        $pw = (string) config('korderdesk.demo_password');
        if (! config('korderdesk.demo') || $pw === '') {
            return;
        }
        User::updateOrCreate(['email' => config('korderdesk.demo_email')], ['name' => 'デモ', 'password' => Hash::make($pw)]);
    }
}
