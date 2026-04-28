<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DisciplinaryHistory extends Model
{
    public $timestamps = false;
    protected $table = 'disciplinary_history';
    protected $fillable = ['record_id', 'old_status', 'new_status', 'actor_id', 'reason', 'created_at'];
    protected $casts = ['created_at' => 'datetime'];
}
