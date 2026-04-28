<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CatalogTag extends Model
{
    public $timestamps = false;
    protected $fillable = ['token'];
}
