<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlaylistItem extends Model
{
    public $timestamps = false;
    protected $fillable = ['playlist_id', 'content_type', 'content_id', 'order_index'];
}
