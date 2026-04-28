<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NotificationReceipt extends Model
{
    public $timestamps = false;
    protected $primaryKey = null;
    public $incrementing = false;
    protected $fillable = ['notification_id', 'recipient_user_id', 'delivered_at', 'read_at'];
    protected $casts = ['delivered_at' => 'datetime', 'read_at' => 'datetime'];
}
