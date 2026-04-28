<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DisciplinaryType extends Model
{
    protected $fillable = ['name', 'category', 'default_expiration_days', 'active_flag'];
    protected $casts = ['active_flag' => 'boolean'];
}
