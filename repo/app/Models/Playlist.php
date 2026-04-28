<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Playlist extends Model
{
    protected $fillable = [
        'title', 'artist', 'duration_seconds', 'audio_quality',
        'owner_id', 'publish_state', 'semantic_version',
        'cover_art_file_ref', 'cover_art_sha256',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(PlaylistItem::class)->orderBy('order_index');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(CatalogTag::class, 'playlist_tags', 'playlist_id', 'tag_id');
    }
}
