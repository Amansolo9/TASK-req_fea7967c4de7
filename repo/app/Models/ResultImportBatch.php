<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ResultImportBatch extends Model
{
    protected $fillable = ['created_by', 'filename', 'row_count', 'status'];
    public function rows(): HasMany { return $this->hasMany(ResultImportRow::class, 'batch_id'); }
}
