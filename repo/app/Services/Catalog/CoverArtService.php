<?php

namespace App\Services\Catalog;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class CoverArtService
{
    public function store(UploadedFile $file): array
    {
        $max = (int) config('meridian.catalog.cover_art_max_bytes');
        if ($file->getSize() > $max) {
            throw new \InvalidArgumentException('cover_art exceeds 5 MB limit');
        }
        if (!in_array($file->getMimeType(), ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new \InvalidArgumentException('cover_art must be jpeg/png/webp');
        }
        $hash = hash_file('sha256', $file->getRealPath());
        $name = $hash.'.'.$file->guessExtension();
        Storage::disk('covers')->putFileAs('', $file, $name);
        return [
            'file_ref' => 'covers/'.$name,
            'sha256' => $hash,
        ];
    }
}
