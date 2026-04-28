<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Album extends Model
{
    protected $fillable = [
        'title', 'artist', 'duration_seconds', 'audio_quality',
        'publish_state', 'semantic_version',
        'cover_art_file_ref', 'cover_art_sha256',
    ];

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(CatalogTag::class, 'album_tags', 'album_id', 'tag_id');
    }
}
