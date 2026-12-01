<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** 案件の明細 */
class CaseLine extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    public function orderCase(): BelongsTo { return $this->belongsTo(OrderCase::class, 'case_id'); }

    public function supplier(): BelongsTo { return $this->belongsTo(Supplier::class); }
}
