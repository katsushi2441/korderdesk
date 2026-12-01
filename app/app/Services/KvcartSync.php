<?php

namespace App\Services;

use App\Models\CaseLine;
use App\Models\OrderCase;
use App\Models\Supplier;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;

/**
 * 通販サイト（kvcart）の注文を、読むだけで案件に取り込む（2026-12-01）。
 * 段階の決め方（いちばん進んだもの）:
 *   キャンセル → cancelled / 出荷済み → shipped / 仕入先に発注書を送った → po_sent /
 *   銀行振込で入金前: 「お振込先のご案内」を送っていれば awaiting_payment、まだなら ordered / それ以外 → ordered
 * 段階は先へ進めるだけで、戻さない（人が korderdesk で先へ進めた案件を、通販サイトの古い印で戻さないため）。
 * 仕入先（kvcart の suppliers）も読み込む。通販サイトには書き込まない。
 */
class KvcartSync
{
    private const RANK = ['inquiry' => 0, 'checking' => 1, 'quoted' => 2, 'ordered' => 3, 'awaiting_payment' => 4, 'po_sent' => 5, 'ship_notice' => 6, 'shipped' => 7, 'lost' => 8, 'cancelled' => 8];

    public static function pdo(?string $db = null): PDO
    {
        $db = $db ?: (string) config('korderdesk.kvcart_db');
        if ($db === '' || ! is_file($db)) {
            throw new RuntimeException('kvcart のデータベースが見つかりません（KORDERDESK_KVCART_DB）');
        }
        $flagKey = class_exists(\Pdo\Sqlite::class) ? \Pdo\Sqlite::ATTR_OPEN_FLAGS : PDO::SQLITE_ATTR_OPEN_FLAGS;
        $ro = class_exists(\Pdo\Sqlite::class) ? \Pdo\Sqlite::OPEN_READONLY : PDO::SQLITE_OPEN_READONLY;
        return new PDO('sqlite:'.$db, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, $flagKey => $ro, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    }

    private static function has(PDO $pdo, string $table): bool
    {
        return (bool) $pdo->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name=".$pdo->quote($table))->fetchColumn();
    }

    public static function run(?string $db = null, ?string $since = null): array
    {
        $pdo = self::pdo($db);
        $n = ['suppliers' => 0, 'new' => 0, 'advanced' => 0, 'same' => 0];
        if (self::has($pdo, 'suppliers')) {
            foreach ($pdo->query('SELECT code, name, contact, email, cc, tel, note FROM suppliers') as $s) {
                Supplier::updateOrCreate(['code' => $s['code']], array_filter(['name' => $s['name'] ?: $s['code'], 'contact' => $s['contact'],
                    'email' => $s['email'], 'cc' => $s['cc'], 'tel' => $s['tel']], fn ($v) => $v !== null && $v !== ''));
                $n['suppliers']++;
            }
        }
        $sup = Supplier::pluck('id', 'code')->all();
        $hasPo = self::has($pdo, 'purchase_orders');
        $po = $pdo->prepare('SELECT supplier, po_no, sent_at, sent_to FROM purchase_orders WHERE order_id = ? AND sent_at IS NOT NULL ORDER BY id');
        $mails = $pdo->prepare('SELECT at, subject, ok FROM order_mails WHERE order_id = ? ORDER BY id');
        $items = $pdo->prepare('SELECT name, model_number, unit, qty FROM order_items WHERE order_id = ? ORDER BY id');
        $q = 'SELECT * FROM orders WHERE hidden = 0'.($since ? ' AND created_at >= '.$pdo->quote($since) : '').' ORDER BY id';
        foreach ($pdo->query($q)->fetchAll() as $o) {
            $mails->execute([$o['id']]);
            $ml = $mails->fetchAll();
            $pos = [];
            if ($hasPo) {
                $po->execute([$o['id']]);
                $pos = $po->fetchAll();
            }
            $bankNotice = collect($ml)->first(fn ($m) => $m['ok'] && str_contains((string) $m['subject'], 'お振込先'));
            $stage = match (true) {
                (bool) $o['cancelled'] => 'cancelled',
                (bool) $o['f_shipped'] => 'shipped',
                (bool) $pos => 'po_sent',
                $o['payment'] === 'bank' && ! $o['f_paid'] => $bankNotice ? 'awaiting_payment' : 'ordered',
                default => 'ordered',
            };
            DB::transaction(function () use ($o, $stage, $pos, $ml, $items, $sup, &$n) {
                $c = OrderCase::where('store_order_ref', $o['code'])->first();
                $fields = ['kind' => 'order', 'source' => 'web', 'customer_name' => $o['name'], 'customer_company' => $o['company'] ?: null,
                    'customer_email' => $o['email'], 'payment' => $o['payment'] === 'stripe' ? 'card' : $o['payment'], 'amount' => (int) $o['total'],
                    'tracking' => $o['tracking'] ?: null];
                if (! $c) {
                    $items->execute([$o['id']]);
                    $its = $items->fetchAll();
                    $first = $its[0]['name'] ?? '注文';
                    $c = OrderCase::create($fields + ['store_order_ref' => $o['code'], 'stage' => 'ordered', 'waiting_on' => 'us',
                        'title' => mb_strimwidth(($o['company'] ?: $o['name']).'｜'.$first.(count($its) > 1 ? ' ほか'.(count($its) - 1).'点' : ''), 0, 120, '…'),
                        'created_at' => $o['created_at'], 'last_event_at' => $o['created_at']]);
                    foreach ($its as $it) {
                        $code = preg_match('/^([A-Z]{2,5})\d{0,2}-(.+)$/', (string) $it['model_number'], $m) ? $m : null;
                        CaseLine::create(['case_id' => $c->id, 'code' => $it['model_number'], 'name' => (string) $it['name'], 'qty' => (int) $it['qty'],
                            'price' => $it['unit'] !== null ? (int) $it['unit'] : null, 'supplier_id' => $code ? ($sup[$code[1]] ?? null) : null]);
                    }
                    $c->events()->create(['at' => $o['created_at'], 'type' => 'web', 'summary' => '通販サイトで注文（'.$o['code'].'・'.($o['payment'] === 'bank' ? '銀行振込' : 'カード').'・'.number_format((int) $o['total']).'円）', 'by' => '通販サイト']);
                    foreach ($ml as $m) {
                        $c->events()->create(['at' => $m['at'], 'type' => 'mail_out', 'summary' => (string) $m['subject'], 'by' => '通販サイト']);
                    }
                    foreach ($pos as $p) {
                        $c->events()->create(['at' => $p['sent_at'], 'type' => 'po', 'summary' => '発注書 '.$p['po_no'].' を '.$p['supplier'].' に送った', 'by' => '通販サイト']);
                    }
                    if ($o['paid_at']) {
                        $c->events()->create(['at' => $o['paid_at'], 'type' => 'payment', 'summary' => '入金を確認', 'by' => '通販サイト']);
                    }
                    if ($o['shipped_at']) {
                        $c->events()->create(['at' => $o['shipped_at'], 'type' => 'shipped', 'summary' => '出荷'.($o['tracking'] ? '（送り状 '.$o['tracking'].'）' : ''), 'by' => '通販サイト']);
                    }
                    $last = $c->events()->max('at');
                    $c->forceFill(['last_event_at' => $last])->saveQuietly();
                    if ($stage !== 'ordered') {
                        $c->forceFill(['stage' => $stage, 'waiting_on' => OrderCase::STAGES[$stage][1],
                            'closed_at' => OrderCase::STAGES[$stage][2] ? $last : null,
                            'result' => ['shipped' => 'won', 'cancelled' => 'cancelled'][$stage] ?? null])->saveQuietly();
                    }
                    $n['new']++;
                    return;
                }
                $c->forceFill($fields)->saveQuietly();
                if ((self::RANK[$stage] ?? 0) > (self::RANK[$c->stage] ?? 0)) {
                    $c->moveTo($stage, '通販サイトの記録で '.OrderCase::stageLabel($c->stage).' → '.OrderCase::stageLabel($stage), '通販サイト');
                    $n['advanced']++;
                } else {
                    $n['same']++;
                }
            });
        }
        return $n;
    }
}
