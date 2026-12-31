<?php

namespace App\Mcp;

use App\Models\CaseLine;
use App\Models\OrderCase;
use App\Models\Supplier;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * MCP の道具（2026-12-01）。AI ができるのは、ここにある操作だけ。
 * AI は、届いたメールを案件にし、記録を足し、段階を進める（メールを処理した担当として）。
 * AI がしたことは、記録の「だれ」に AI と残る。案件を消すことはできない。金額は渡された数字だけを入れる（推測で入れない）。
 */
class Tools
{
    public static function definitions(): array
    {
        $o = fn (array $props = [], array $req = []) => ['type' => 'object', 'properties' => (object) $props, 'required' => $req];
        $int = fn (string $d) => ['type' => 'integer', 'description' => $d];
        $str = fn (string $d) => ['type' => 'string', 'description' => $d];
        $stage = ['type' => 'string', 'enum' => array_keys(OrderCase::STAGES), 'description' => implode('・', array_map(fn ($k, $v) => "$k=$v[0]（{$v[1]}待ち）", array_keys(OrderCase::STAGES), OrderCase::STAGES))];
        $etype = ['type' => 'string', 'enum' => array_keys(OrderCase::EVENT_TYPES), 'description' => implode('・', array_map(fn ($k, $v) => "$k=$v", array_keys(OrderCase::EVENT_TYPES), OrderCase::EVENT_TYPES))];
        return [
            ['name' => 'list_cases', 'description' => '案件の一覧（終わっていないもの。止まっている日数の長い順）。誰待ち・段階・言葉（件名・お客様・メール・受注番号）で絞れる。', 'inputSchema' => $o([
                'waiting_on' => ['type' => 'string', 'enum' => array_keys(OrderCase::WAITING), 'description' => 'us=当社・customer=お客様・supplier=仕入先'],
                'stage' => $stage, 'q' => $str('件名・お客様・メール・受注番号の一部'), 'include_closed' => ['type' => 'boolean', 'description' => '終わった案件も含める'],
                'limit' => $int('最大件数（既定 50）')])],
            ['name' => 'get_case', 'description' => '案件の中身（お客様・明細・次にやること・記録）。', 'inputSchema' => $o(['case_id' => $int('案件の id')], ['case_id'])],
            ['name' => 'create_case', 'description' => '案件を作る（メールで来た見積依頼・注文・仕入先への確認など）。同じお客様の進行中の案件がないか、先に list_cases で確かめる。', 'inputSchema' => $o([
                'kind' => ['type' => 'string', 'enum' => array_keys(OrderCase::KINDS), 'description' => 'quote=見積依頼・order=注文・supplier=仕入先への確認'],
                'title' => $str('件名（「会社名｜品名の見積」など）'), 'stage' => $stage,
                'customer_company' => $str('会社'), 'customer_name' => $str('お名前'), 'customer_email' => $str('メール'),
                'supplier_code' => $str('仕入先の記号（ABC など。先に画面の「仕入先」で登録したもの。登録の無い記号は受け取らない）'), 'amount' => $int('合計（税込）。メールに書かれた金額だけ'),
                'next_action' => $str('次にやること'), 'due_on' => $str('期日（YYYY-MM-DD の形だけ。「来週」は受け取らない）'),
                'lines' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => (object) ['code' => ['type' => 'string'], 'name' => ['type' => 'string'], 'qty' => ['type' => 'integer'], 'price' => ['type' => 'integer', 'description' => '売価（税抜・1つ）']]], 'description' => '明細'],
                'summary' => $str('最初の記録（「見積依頼のメールが届いた」など）'), 'body' => $str('メールの本文など'), 'mail_ref' => $str('メールの手がかり（フォルダ・UID・Message-ID）')], ['kind', 'title', 'summary'])],
            ['name' => 'add_event', 'description' => '案件に記録を足す（届いたメール・送ったメール・メモなど）。段階は変わらない。', 'inputSchema' => $o([
                'case_id' => $int('案件の id'), 'type' => $etype, 'summary' => $str('ひとこと'), 'body' => $str('本文'), 'mail_ref' => $str('メールの手がかり')], ['case_id', 'type', 'summary'])],
            ['name' => 'move_case', 'description' => '案件の段階を変える（記録が1行残る）。誰待ちかは段階で決まる。次にやること・期日・送り状番号も直せる。', 'inputSchema' => $o([
                'case_id' => $int('案件の id'), 'stage' => $stage, 'summary' => $str('何をしたか'), 'next_action' => $str('次にやること'),
                'due_on' => $str('期日（YYYY-MM-DD の形だけ。「来週」は受け取らない）'), 'tracking' => $str('送り状番号')], ['case_id', 'stage', 'summary'])],
        ];
    }

    private static function brief(OrderCase $c): array
    {
        return ['id' => $c->id, 'kind' => OrderCase::KINDS[$c->kind] ?? $c->kind, 'title' => $c->title, 'stage' => OrderCase::stageLabel($c->stage),
            'waiting_on' => OrderCase::WAITING[$c->waiting_on] ?? $c->waiting_on, 'idle_days' => $c->idleDays(), 'customer' => trim(($c->customer_company ?? '').' '.($c->customer_name ?? '')),
            'customer_email' => $c->customer_email, 'amount' => $c->amount, 'next_action' => $c->next_action, 'due_on' => $c->due_on?->toDateString(),
            'store_order_ref' => $c->store_order_ref, 'url' => rtrim(config('app.url'), '/').'/admin/cases/'.$c->id];
    }

    /** 期日を確かめる。YYYY-MM-DD の形で、暦にある日だけを通す（無い日を別の日に直さない）。空は null */
    private static function due(mixed $v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }
        $d = is_string($v) ? DateTimeImmutable::createFromFormat('!Y-m-d', $v) : false;
        if (! $d || $d->format('Y-m-d') !== $v) {
            throw new RuntimeException('期日は YYYY-MM-DD の形で、暦にある日を入れてください（例: 2027-01-20）。何も変えていません: '.(is_scalar($v) ? $v : '（文字ではない値）'));
        }
        return $v;
    }

    /** 仕入先を記号で探す。無い記号は、空のまま進めずに知らせる */
    private static function supplier(mixed $code): ?Supplier
    {
        if ($code === null || $code === '') {
            return null;
        }
        $s = is_scalar($code) ? Supplier::where('code', (string) $code)->first() : null;
        if (! $s) {
            $known = Supplier::whereNotNull('code')->orderBy('code')->limit(50)->pluck('code')->implode('・');
            throw new RuntimeException('その仕入先の記号は登録されていません。何も変えていません: '.(is_scalar($code) ? $code : '（文字ではない値）').($known !== '' ? '（登録済み: '.$known.'）' : '（登録済みの仕入先はありません。先に画面で登録してください）'));
        }
        return $s;
    }

    /** 1つの操作は、全部できたときだけ残す（途中で失敗したら、書きかけを残さない） */
    public static function call(string $name, array $a, string $client): array
    {
        return DB::transaction(fn () => self::run($name, $a, $client));
    }

    private static function run(string $name, array $a, string $client): array
    {
        $by = 'AI（'.$client.'）';
        switch ($name) {
            case 'list_cases':
                $q = OrderCase::query();
                if (empty($a['include_closed'])) {
                    $q->whereNotIn('stage', array_keys(array_filter(OrderCase::STAGES, fn ($s) => $s[2])));
                }
                foreach (['waiting_on', 'stage'] as $k) {
                    if (! empty($a[$k])) {
                        $q->where($k, $a[$k]);
                    }
                }
                if (! empty($a['q'])) {
                    $w = '%'.$a['q'].'%';
                    $q->where(fn ($x) => $x->where('title', 'like', $w)->orWhere('customer_company', 'like', $w)->orWhere('customer_name', 'like', $w)
                        ->orWhere('customer_email', 'like', $w)->orWhere('store_order_ref', 'like', $w));
                }
                $rows = $q->orderBy('last_event_at')->limit(min(500, max(1, (int) ($a['limit'] ?? 50))))->get()->map(fn ($c) => self::brief($c))->all();
                return [$rows, count($rows).'件'];
            case 'get_case':
                $c = OrderCase::with('lines', 'supplier')->findOrFail((int) $a['case_id']);
                return [self::brief($c) + ['supplier' => $c->supplier?->only(['code', 'name', 'contact', 'email']), 'payment' => $c->payment, 'tracking' => $c->tracking, 'memo' => $c->memo,
                    'lines' => $c->lines->map->only(['code', 'name', 'qty', 'price', 'cost'])->all(),
                    'events' => $c->events()->limit(50)->get(['at', 'type', 'summary', 'body', 'mail_ref', 'by'])
                        ->map(fn ($e) => ['at' => $e->at?->toIso8601String()] + $e->only(['type', 'summary', 'body', 'mail_ref', 'by']))->all()], '#'.$c->id];
            case 'create_case':
                $stage = $a['stage'] ?? 'inquiry';
                if (! isset(OrderCase::STAGES[$stage])) {
                    throw new RuntimeException('その段階はありません: '.$stage);
                }
                $sup = self::supplier($a['supplier_code'] ?? null);
                $c = OrderCase::create(['kind' => $a['kind'] ?? 'quote', 'title' => mb_substr((string) $a['title'], 0, 200), 'stage' => $stage,
                    'waiting_on' => OrderCase::STAGES[$stage][1], 'source' => 'mail', 'customer_company' => $a['customer_company'] ?? null,
                    'customer_name' => $a['customer_name'] ?? null, 'customer_email' => $a['customer_email'] ?? null, 'supplier_id' => $sup?->id,
                    'amount' => isset($a['amount']) ? (int) $a['amount'] : null, 'next_action' => $a['next_action'] ?? null, 'due_on' => self::due($a['due_on'] ?? null), 'last_event_at' => now()]);
                foreach ((array) ($a['lines'] ?? []) as $l) {
                    CaseLine::create(['case_id' => $c->id, 'code' => $l['code'] ?? null, 'name' => (string) ($l['name'] ?? $l['code'] ?? '品名なし'),
                        'qty' => (int) ($l['qty'] ?? 1), 'price' => isset($l['price']) ? (int) $l['price'] : null, 'supplier_id' => $sup?->id]);
                }
                $c->addEvent(($a['kind'] ?? '') === 'supplier' ? 'mail_out' : 'mail_in', (string) $a['summary'], ['body' => $a['body'] ?? null, 'mail_ref' => $a['mail_ref'] ?? null, 'by' => $by]);
                return [self::brief($c->fresh()), '作成 #'.$c->id.' '.$c->title];
            case 'add_event':
                $c = OrderCase::findOrFail((int) $a['case_id']);
                if (! isset(OrderCase::EVENT_TYPES[$a['type'] ?? ''])) {
                    throw new RuntimeException('その種類はありません: '.($a['type'] ?? ''));
                }
                $e = $c->addEvent($a['type'], (string) $a['summary'], ['body' => $a['body'] ?? null, 'mail_ref' => $a['mail_ref'] ?? null, 'by' => $by]);
                return [['case_id' => $c->id, 'event_id' => $e->id], '#'.$c->id.' '.$a['type']];
            case 'move_case':
                $c = OrderCase::findOrFail((int) $a['case_id']);
                $set = array_filter(['next_action' => $a['next_action'] ?? null, 'tracking' => $a['tracking'] ?? null], fn ($v) => $v !== null);
                if (($due = self::due($a['due_on'] ?? null)) !== null) {   // 空は「変えない」
                    $set['due_on'] = $due;
                }
                $c->forceFill($set)->save();
                $c->moveTo((string) $a['stage'], (string) $a['summary'], $by);
                return [self::brief($c->fresh()), '#'.$c->id.' → '.$a['stage']];
        }
        throw new RuntimeException('その道具はありません: '.$name);
    }
}
