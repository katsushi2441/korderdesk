<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** 仕入先（型番の頭の記号で決まる） */
class Supplier extends Model
{
    protected $guarded = [];

    public function cases(): HasMany { return $this->hasMany(OrderCase::class); }
}
