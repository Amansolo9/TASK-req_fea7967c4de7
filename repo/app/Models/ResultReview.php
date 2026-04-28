<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ResultReview extends Model
{
    protected $fillable = ['result_entry_id', 'reviewer_id', 'review_state', 'review_note', 'signed_off_at'];
    protected $casts = ['signed_off_at' => 'datetime'];
}
