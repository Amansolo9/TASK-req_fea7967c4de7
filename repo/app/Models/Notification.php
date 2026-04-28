<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Notification extends Model
{
    public $timestamps = false;
    protected $fillable = ['run_id', 'recipient_user_id', 'template_id', 'rendered_body', 'delivery_state', 'created_at'];
    protected $casts = ['created_at' => 'datetime'];

    protected static function booted(): void
    {
        static::deleting(function () {
            throw new \RuntimeException('notifications is immutable');
        });
        // Block in-place updates: notification rows are append-only events.
        // Read receipts and delivery transitions live in `notification_receipts`.
        static::updating(function () {
            throw new \RuntimeException('notifications is immutable — record state changes in notification_receipts');
        });
    }
}
