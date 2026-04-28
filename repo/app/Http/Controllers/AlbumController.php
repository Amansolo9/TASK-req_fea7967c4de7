<?php

namespace App\Http\Controllers;

use App\Models\Album;
use App\Services\AuditLogger;
use App\Services\Catalog\CatalogLifecycleService;
use App\Services\Catalog\CoverArtService;
use App\Services\Catalog\DeterministicPaginator;
use App\Services\Catalog\SemVerService;
use App\Services\Catalog\TagNormalizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AlbumController extends Controller
{
    public function __construct(
        protected TagNormalizer $tags,
        protected CoverArtService $covers,
        protected CatalogLifecycleService $lifecycle,
        protected DeterministicPaginator $paginator,
        protected AuditLogger $audit,
    ) {}

    public function index(Request $request)
    {
        $q = Album::query()->with('tags');
        \App\Services\ScopedAccess::applyTo(
            $q,
            \App\Services\ScopedAccess::fromRequest($request),
            ['time_field' => 'updated_at']
        );
        if ($request->filled('keyword')) {
            $kw = '%'.$request->string('keyword').'%';
            $q->where(fn ($w) => $w->where('title', 'like', $kw)->orWhere('artist', 'like', $kw));
        }
        if ($request->filled('artist')) $q->where('artist', $request->string('artist'));
        if ($request->filled('publish_state')) $q->where('publish_state', $request->string('publish_state'));
        if ($request->filled('duration_min')) $q->where('duration_seconds', '>=', (int) $request->input('duration_min'));
        if ($request->filled('duration_max')) $q->where('duration_seconds', '<=', (int) $request->input('duration_max'));
        if ($request->filled('tag')) {
            $q->whereHas('tags', fn ($t) => $t->where('token', $request->string('tag')));
        }

        $sort = [];
        $sortField = $request->input('sort', 'updated_at');
        $dir = $request->input('dir', 'desc');
        if (in_array($sortField, ['updated_at', 'title', 'artist', 'duration_seconds'], true)) {
            $sort[] = [$sortField, $dir];
        }

        $result = $this->paginator->paginate(
            $q,
            $sort,
            (int) $request->input('page', 1),
            (int) $request->input('per_page', 20)
        );
        return $this->envelope($request, $result);
    }

    public function show(Request $request, int $id)
    {
        $album = Album::with('tags')->findOrFail($id);
        $scope = \App\Services\ScopedAccess::fromRequest($request);
        if (!\App\Services\ScopedAccess::permits($scope, ['updated_at' => $album->updated_at?->toIso8601String()], ['time_field' => 'updated_at'])) {
            throw new \Illuminate\Auth\Access\AuthorizationException('album is outside data scope');
        }
        return $this->envelope($request, $album);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'title' => 'required|string|min:1|max:200',
            'artist' => 'required|string|min:1|max:200',
            'duration_seconds' => 'required|integer|min:1|max:7200',
            'audio_quality' => ['required', Rule::in(config('meridian.catalog.audio_quality'))],
            'tags' => 'sometimes|array|max:'.config('meridian.catalog.tag_max_count'),
            'tags.*' => 'string',
            'cover_art' => 'sometimes|file|max:'.((int) config('meridian.catalog.cover_art_max_bytes') / 1024),
        ]);

        $album = DB::transaction(function () use ($request, $data) {
            $cover = $request->hasFile('cover_art') ? $this->covers->store($request->file('cover_art')) : null;
            $album = Album::create([
                'title' => $data['title'],
                'artist' => $data['artist'],
                'duration_seconds' => $data['duration_seconds'],
                'audio_quality' => $data['audio_quality'],
                'publish_state' => 'draft',
                'semantic_version' => '0.1.0',
                'cover_art_file_ref' => $cover['file_ref'] ?? null,
                'cover_art_sha256' => $cover['sha256'] ?? null,
            ]);
            if (!empty($data['tags'])) {
                $tokens = $this->tags->normalize($data['tags']);
                $album->tags()->sync($this->tags->persist($tokens));
            }
            return $album;
        });
        $this->audit->record($request->user(), 'album.create', 'album', $album->id, $request->attributes->get('request_id'), null, $album->toArray());
        return $this->envelope($request, $album->fresh('tags'), null, 201);
    }

    public function update(Request $request, int $id)
    {
        $album = Album::findOrFail($id);
        $data = $request->validate([
            'title' => 'sometimes|string|min:1|max:200',
            'artist' => 'sometimes|string|min:1|max:200',
            'duration_seconds' => 'sometimes|integer|min:1|max:7200',
            'audio_quality' => ['sometimes', Rule::in(config('meridian.catalog.audio_quality'))],
            'tags' => 'sometimes|array|max:'.config('meridian.catalog.tag_max_count'),
            'tags.*' => 'string',
            'cover_art' => 'sometimes|file|max:'.((int) config('meridian.catalog.cover_art_max_bytes') / 1024),
        ]);
        $before = $album->toArray();
        DB::transaction(function () use ($request, $album, $data) {
            if ($request->hasFile('cover_art')) {
                $cover = $this->covers->store($request->file('cover_art'));
                $album->cover_art_file_ref = $cover['file_ref'];
                $album->cover_art_sha256 = $cover['sha256'];
            }
            foreach (['title', 'artist', 'duration_seconds', 'audio_quality'] as $f) {
                if (array_key_exists($f, $data)) $album->$f = $data[$f];
            }
            // bump patch on update
            $album->semantic_version = SemVerService::bump($album->semantic_version, 'patch');
            $album->save();
            if (array_key_exists('tags', $data)) {
                $tokens = $this->tags->normalize($data['tags']);
                $album->tags()->sync($this->tags->persist($tokens));
            }
        });
        $this->audit->record($request->user(), 'album.update', 'album', $album->id, $request->attributes->get('request_id'), $before, $album->fresh()->toArray());
        return $this->envelope($request, $album->fresh('tags'));
    }

    public function publish(Request $request, int $id)
    {
        $album = Album::findOrFail($id);
        $this->lifecycle->transition($album, 'published', $request->user()?->getKey(), $request->input('bump', 'minor'));
        $this->audit->record($request->user(), 'album.publish', 'album', $album->id, $request->attributes->get('request_id'), null, $album->fresh()->toArray());
        return $this->envelope($request, $album->fresh());
    }

    public function unpublish(Request $request, int $id)
    {
        $album = Album::findOrFail($id);
        $this->lifecycle->transition($album, 'unpublished', $request->user()?->getKey(), 'patch');
        $this->audit->record($request->user(), 'album.unpublish', 'album', $album->id, $request->attributes->get('request_id'), null, $album->fresh()->toArray());
        return $this->envelope($request, $album->fresh());
    }
}
