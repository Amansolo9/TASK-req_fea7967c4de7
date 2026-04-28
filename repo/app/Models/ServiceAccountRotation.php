<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServiceAccountRotation extends Model
{
    public $timestamps = false;
    protected $fillable = ['service_account_id', 'rotated_by', 'rotated_at', 'reason'];
    protected $casts = ['rotated_at' => 'datetime'];
}
