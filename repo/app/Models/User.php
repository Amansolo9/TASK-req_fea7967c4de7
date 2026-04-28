<?php

namespace App\Models;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class User extends Model implements Authenticatable
{
    protected $fillable = ['username', 'password_hash', 'role_id', 'status', 'failed_login_count', 'lockout_until', 'last_login_at'];
    protected $hidden = ['password_hash'];
    protected $casts = [
        'lockout_until' => 'datetime',
        'last_login_at' => 'datetime',
    ];

    public function role(): BelongsTo { return $this->belongsTo(Role::class); }
    public function tokens(): HasMany { return $this->hasMany(AuthToken::class); }
    public function dataScopes(): HasMany {
        return $this->hasMany(DataScope::class, 'principal_id')->where('principal_type', 'user');
    }

    public function hasPermission(string $key): bool
    {
        if (!$this->role) return false;
        return $this->role->permissions()->where('key', $key)->exists()
            || $this->role->permissions()->where('key', 'admin.all')->exists();
    }

    public function isServiceAccount(): bool { return false; }

    // Authenticatable contract
    public function getAuthIdentifierName() { return 'id'; }
    public function getAuthIdentifier() { return $this->getKey(); }
    public function getAuthPasswordName() { return 'password_hash'; }
    public function getAuthPassword() { return $this->password_hash; }
    public function getRememberToken() { return null; }
    public function setRememberToken($value) {}
    public function getRememberTokenName() { return null; }
}
