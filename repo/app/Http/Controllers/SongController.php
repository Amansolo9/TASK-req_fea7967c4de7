<?php

namespace App\Http\Controllers;

use App\Http\Requests\SongRequest;
use App\Models\Song;
use App\Services\AuditLogger;
use App\Services\Catalog\CatalogLifecycleService;
use App\Services\Catalog\CoverArtService;
use App\Services\Catalog\DeterministicPaginator;
use App\Services\Catalog\TagNormalizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SongController extends Controller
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
        $q = Song::query();

        \App\Services\ScopedAccess::applyTo(
            $q,
            \App\Services\ScopedAccess::fromRequest($request),
            ['time_field' => 'updated_at']
        );

        if ($request->filled('keyword')) {
            $kw = '%'.$request->string('keyword').'%';
            $q->where(function ($w) use ($kw) {
                $w->where('title', 'like', $kw)->orWhere('artist', 'like', $kw);
            });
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

        $page = (int) $request->input('page', 1);
        $per = (int) $request->input('per_page', 20);
        $result = $this->paginator->paginate($q->with('tags'), $sort, $page, $per);
        return $this->envelope($request, $result);
    }

    public function show(Request $request, int $id)
    {
        $song = Song::with('tags')->findOrFail($id);
        $scope = \App\Services\ScopedAccess::fromRequest($request);
        if (!\App\Services\ScopedAccess::permits($scope, ['updated_at' => $song->updated_at?->toIso8601String()], ['time_field' => 'updated_at'])) {
            throw new \Illuminate\Auth\Access\AuthorizationException('song is outside data scope');
        }
        return $this->envelope($request, $song);
    }

    public function store(SongRequest $request)
    {
        $data = $request->validated();
        $song = DB::transaction(function () use ($request, $data) {
            $cover = $request->hasFile('cover_art') ? $this->covers->store($request->file('cover_art')) : null;

            $song = Song::create([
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
                $ids = $this->tags->persist($tokens);
                $song->tags()->sync($ids);
            }
            return $song;
        });
        $this->audit->record($request->user(), 'song.create', 'song', $song->id, $request->attributes->get('request_id'), null, $song->toArray());
        return $this->envelope($request, $song->fresh('tags'), null, 201);
    }

    public function update(SongRequest $request, int $id)
    {
        $song = Song::findOrFail($id);
        $before = $song->toArray();
        $data = $request->validated();

        DB::transaction(function () use ($request, $song, $data) {
            if ($request->hasFile('cover_art')) {
                $cover = $this->covers->store($request->file('cover_art'));
                $song->cover_art_file_ref = $cover['file_ref'];
                $song->cover_art_sha256 = $cover['sha256'];
            }
            foreach (['title', 'artist', 'duration_seconds', 'audio_quality'] as $f) {
                if (array_key_exists($f, $data)) $song->$f = $data[$f];
            }
            $song->save();
            if (array_key_exists('tags', $data)) {
                $tokens = $this->tags->normalize($data['tags']);
                $ids = $this->tags->persist($tokens);
                $song->tags()->sync($ids);
            }
        });
        $this->audit->record($request->user(), 'song.update', 'song', $song->id, $request->attributes->get('request_id'), $before, $song->fresh()->toArray());
        return $this->envelope($request, $song->fresh('tags'));
    }

    public function publish(Request $request, int $id)
    {
        $bump = $request->input('bump', 'minor');
        $song = Song::findOrFail($id);
        $before = $song->toArray();
        $this->lifecycle->transition($song, 'published', $request->user()?->getKey(), $bump);
        $this->audit->record($request->user(), 'song.publish', 'song', $song->id, $request->attributes->get('request_id'), $before, $song->fresh()->toArray());
        return $this->envelope($request, $song->fresh());
    }

    public function unpublish(Request $request, int $id)
    {
        $song = Song::findOrFail($id);
        $before = $song->toArray();
        $this->lifecycle->transition($song, 'unpublished', $request->user()?->getKey(), 'patch');
        $this->audit->record($request->user(), 'song.unpublish', 'song', $song->id, $request->attributes->get('request_id'), $before, $song->fresh()->toArray());
        return $this->envelope($request, $song->fresh());
    }
}
