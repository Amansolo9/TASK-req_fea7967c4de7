<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ResultImportRow extends Model
{
    public $timestamps = false;
    protected $fillable = ['batch_id', 'row_index', 'raw_payload', 'validation_errors', 'accepted_flag'];
    protected $casts = ['raw_payload' => 'array', 'validation_errors' => 'array', 'accepted_flag' => 'boolean'];
}
