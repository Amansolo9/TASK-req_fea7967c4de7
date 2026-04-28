<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditEntry extends Model
{
    public $timestamps = false;
    protected $table = 'audit_log';
    protected $fillable = ['actor_type', 'actor_id', 'action', 'resource_type', 'resource_id', 'request_id',
        'before_hash', 'after_hash', 'before_redacted', 'after_redacted', 'created_at'];
    protected $casts = ['before_redacted' => 'array', 'after_redacted' => 'array', 'created_at' => 'datetime'];
}
