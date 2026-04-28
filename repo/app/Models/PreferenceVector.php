<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PreferenceVector extends Model
{
    protected $primaryKey = 'user_id';
    public $incrementing = false;
    public $timestamps = false;
    protected $fillable = ['user_id', 'vector_blob', 'updated_at'];
    protected $casts = ['vector_blob' => 'array', 'updated_at' => 'datetime'];
}
