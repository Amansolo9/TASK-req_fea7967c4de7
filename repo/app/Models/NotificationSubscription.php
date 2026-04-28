<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NotificationSubscription extends Model
{
    protected $fillable = ['user_id', 'template_id', 'enabled', 'preferences'];
    protected $casts = ['enabled' => 'boolean', 'preferences' => 'array'];
}
