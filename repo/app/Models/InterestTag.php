<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InterestTag extends Model
{
    protected $primaryKey = null;
    public $incrementing = false;
    public $timestamps = false;
    protected $fillable = ['user_id', 'tag', 'score', 'updated_at'];
    protected $casts = ['updated_at' => 'datetime'];
}
