<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BackupRun extends Model
{
    protected $fillable = ['started_at', 'completed_at', 'status', 'target_path', 'error'];
    protected $casts = ['started_at' => 'datetime', 'completed_at' => 'datetime'];
}
