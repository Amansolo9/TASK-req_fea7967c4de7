<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BehaviorEvent extends Model
{
    public $timestamps = false;
    protected $fillable = ['user_id', 'event_type', 'target_type', 'target_id', 'payload_blob', 'created_at'];
    protected $casts = ['payload_blob' => 'array', 'created_at' => 'datetime'];

    protected static function booted(): void
    {
        static::updating(function () {
            throw new \RuntimeException('behavior_events is immutable');
        });
        static::deleting(function () {
            throw new \RuntimeException('behavior_events is immutable');
        });
    }
}
