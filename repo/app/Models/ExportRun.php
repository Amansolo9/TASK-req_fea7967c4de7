<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExportRun extends Model
{
    protected $fillable = ['export_type', 'initiated_by', 'request_id', 'file_path', 'status', 'parameters'];
    protected $casts = ['parameters' => 'array'];
}
