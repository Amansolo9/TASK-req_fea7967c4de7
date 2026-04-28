<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DisciplinaryRecord extends Model
{
    protected $fillable = ['subject_user_id', 'type_id', 'leader_profile_id', 'evaluation_cycle_id', 'status', 'expires_at', 'reason'];
    protected $casts = ['expires_at' => 'datetime'];

    public function type(): BelongsTo { return $this->belongsTo(DisciplinaryType::class, 'type_id'); }
    public function history(): HasMany { return $this->hasMany(DisciplinaryHistory::class, 'record_id'); }
}
