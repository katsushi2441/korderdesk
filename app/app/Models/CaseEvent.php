<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** 案件の記録（届いたメール・送ったメール・メモ・段階の変更など） */
class CaseEvent extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array { return ['at' => 'datetime']; }

    public function orderCase(): BelongsTo { return $this->belongsTo(OrderCase::class, 'case_id'); }
}
