<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CatalogLifecycleHistory extends Model
{
    public $timestamps = false;
    protected $table = 'catalog_lifecycle_history';
    protected $fillable = ['resource_type', 'resource_id', 'old_publish_state', 'new_publish_state', 'old_version', 'new_version', 'actor_id', 'created_at'];
    protected $casts = ['created_at' => 'datetime'];
}
