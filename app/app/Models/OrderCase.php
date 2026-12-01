<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 案件（見積依頼・注文・仕入先への確認）。2026-12-01
 * 段階（stage）ごとに、いま誰待ちか（waiting_on）が決まる。段階を変えると記録（case_events）が1行残る。
 * 止まっている日数は保存せず、最後の記録の日から数える。
 */
class OrderCase extends Model
{
    protected $table = 'cases';

    /** 段階 => [名前, 誰待ちか, 終わりか] */
    public const STAGES = [
        'inquiry' => ['見積依頼を受けた', 'us', false],
        'checking' => ['仕入先に確認中', 'supplier', false],
        'quoted' => ['見積を送った', 'customer', false],
        'ordered' => ['注文を受けた', 'us', false],
        'awaiting_payment' => ['入金待ち', 'customer', false],
        'po_sent' => ['仕入先に発注した', 'supplier', false],
        'ship_notice' => ['出荷の連絡をする', 'us', false],
        'shipped' => ['出荷した', 'none', true],
        'lost' => ['見送り・失注', 'none', true],
        'cancelled' => ['キャンセル', 'none', true],
    ];

    public const WAITING = ['us' => '当社', 'customer' => 'お客様', 'supplier' => '仕入先', 'none' => '—'];

    public const KINDS = ['quote' => '見積依頼', 'order' => '注文', 'supplier' => '仕入先への確認'];

    public const EVENT_TYPES = ['mail_in' => '届いたメール', 'mail_out' => '送ったメール', 'note' => 'メモ', 'stage' => '段階の変更',
        'payment' => '入金', 'po' => '発注', 'shipped' => '出荷', 'web' => '通販サイト'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'last_event_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    public function lines(): HasMany { return $this->hasMany(CaseLine::class, 'case_id'); }

    public function events(): HasMany { return $this->hasMany(CaseEvent::class, 'case_id')->orderByDesc('at')->orderByDesc('id'); }

    public function supplier(): BelongsTo { return $this->belongsTo(Supplier::class); }

    public static function stageLabel(?string $s): string { return self::STAGES[$s][0] ?? (string) $s; }

    public function isOpen(): bool { return ! (self::STAGES[$this->stage][2] ?? false); }

    /** 最後の記録から何日たったか（表示のたびに数える） */
    public function idleDays(): ?int
    {
        $t = $this->last_event_at ?? $this->created_at;
        return $t ? (int) $t->copy()->startOfDay()->diffInDays(now()->startOfDay()) : null;
    }

    /** 記録を1行足す（最後の記録の日も進む） */
    public function addEvent(string $type, string $summary, array $extra = []): CaseEvent
    {
        $e = $this->events()->create(array_merge(['at' => now(), 'type' => $type, 'summary' => mb_substr($summary, 0, 250)], $extra));
        $this->forceFill(['last_event_at' => $e->at])->saveQuietly();
        return $e;
    }

    /** 段階を変える。誰待ちかは段階の決まりに合わせる（$waiting で上書きできる） */
    public function moveTo(string $stage, string $summary = '', ?string $by = null, ?string $waiting = null): void
    {
        if (! isset(self::STAGES[$stage])) {
            throw new \InvalidArgumentException('その段階はありません: '.$stage);
        }
        $from = $this->stage;
        [$label, $w, $end] = self::STAGES[$stage];
        $this->forceFill(['stage' => $stage, 'waiting_on' => $waiting ?? $w,
            'closed_at' => $end ? ($this->closed_at ?? now()) : null,
            'result' => $end ? ['shipped' => 'won', 'lost' => 'lost', 'cancelled' => 'cancelled'][$stage] : null])->save();
        if ($from !== $stage || $summary !== '') {
            $this->addEvent('stage', $summary !== '' ? $summary : self::stageLabel($from).' → '.$label, ['from_stage' => $from, 'to_stage' => $stage, 'by' => $by]);
        }
    }

    /** 明細の合計（税込・売価が入っている行だけ） */
    public function linesTotal(): ?int
    {
        $sum = $this->lines->sum(fn ($l) => ($l->price ?? 0) * $l->qty);
        return $sum ? (int) round($sum * 1.1) : null;
    }
}
