<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NotificationTemplate extends Model
{
    protected $fillable = ['name', 'body_template', 'variable_schema', 'active_flag'];
    protected $casts = ['variable_schema' => 'array', 'active_flag' => 'boolean'];
}
