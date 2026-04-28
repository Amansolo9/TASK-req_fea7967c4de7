<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ResultOutlierFlag extends Model
{
    public $timestamps = false;
    protected $fillable = ['result_entry_id', 'z_score', 'threshold_used', 'flagged_at'];
    protected $casts = ['flagged_at' => 'datetime'];
}
