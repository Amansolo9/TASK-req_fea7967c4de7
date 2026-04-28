<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ResultEntry extends Model
{
    protected $fillable = ['subject_ref_id', 'code', 'value_raw', 'normalized_value', 'unit', 'normalized_unit',
        'reference_range', 'observed_at', 'created_by', 'entry_method', 'state'];
    protected $casts = ['observed_at' => 'datetime'];

    public function review(): HasOne { return $this->hasOne(ResultReview::class); }
    public function outlierFlag(): HasOne { return $this->hasOne(ResultOutlierFlag::class); }
}
