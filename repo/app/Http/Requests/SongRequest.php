<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SongRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        $update = $this->isMethod('PUT') || $this->isMethod('PATCH');
        return [
            'title' => [$update ? 'sometimes' : 'required', 'string', 'min:1', 'max:200'],
            'artist' => [$update ? 'sometimes' : 'required', 'string', 'min:1', 'max:200'],
            'duration_seconds' => [$update ? 'sometimes' : 'required', 'integer', 'min:1', 'max:7200'],
            'audio_quality' => [$update ? 'sometimes' : 'required', Rule::in(config('meridian.catalog.audio_quality'))],
            'tags' => ['sometimes', 'array', 'max:'.config('meridian.catalog.tag_max_count')],
            'tags.*' => ['string'],
            'cover_art' => ['sometimes', 'file', 'max:'.((int) config('meridian.catalog.cover_art_max_bytes') / 1024)],
        ];
    }
}
