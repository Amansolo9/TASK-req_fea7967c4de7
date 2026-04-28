<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NotificationRun extends Model
{
    protected $fillable = ['template_id', 'initiated_by', 'recipient_count', 'status'];
}
