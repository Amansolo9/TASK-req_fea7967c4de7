<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DataScope extends Model
{
    protected $fillable = ['principal_type', 'principal_id', 'campus_or_org_scope', 'subject_scope', 'time_range_scope'];
}
