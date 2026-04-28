<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PopularityAggregate extends Model
{
    public $timestamps = false;
    protected $primaryKey = null;
    public $incrementing = false;
    protected $fillable = ['target_type', 'target_id', 'window_days', 'score', 'computed_at'];
    protected $casts = ['computed_at' => 'datetime'];
}
