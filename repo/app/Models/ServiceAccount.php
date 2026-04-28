<?php

namespace App\Models;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceAccount extends Model implements Authenticatable
{
    protected $fillable = ['name', 'status', 'throttle_per_minute', 'credential_ref_encrypted', 'role_id', 'last_rotated_at'];
    protected $casts = ['last_rotated_at' => 'datetime'];

    public function role(): BelongsTo { return $this->belongsTo(Role::class); }
    public function rotations(): HasMany { return $this->hasMany(ServiceAccountRotation::class); }

    public function isServiceAccount(): bool { return true; }

    public function hasPermission(string $key): bool
    {
        if (!$this->role) return false;
        return $this->role->permissions()->where('key', $key)->exists();
    }

    public function getAuthIdentifierName() { return 'id'; }
    public function getAuthIdentifier() { return $this->getKey(); }
    public function getAuthPasswordName() { return 'credential_ref_encrypted'; }
    public function getAuthPassword() { return $this->credential_ref_encrypted; }
    public function getRememberToken() { return null; }
    public function setRememberToken($value) {}
    public function getRememberTokenName() { return null; }
}
