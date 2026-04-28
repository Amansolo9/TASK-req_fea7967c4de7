<?php

namespace App\Http\Controllers;

use App\Models\Album;
use App\Models\Playlist;
use App\Models\PlaylistItem;
use App\Models\Song;
use App\Services\AuditLogger;
use App\Services\Catalog\CatalogLifecycleService;
use App\Services\Catalog\CoverArtService;
use App\Services\Catalog\DeterministicPaginator;
use App\Services\Catalog\SemVerService;
use App\Services\Catalog\TagNormalizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PlaylistController extends Controller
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
        $q = Playlist::query()->with('items', 'tags');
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
        $p = Playlist::with('items', 'tags')->findOrFail($id);
        $scope = \App\Services\ScopedAccess::fromRequest($request);
        if (!\App\Services\ScopedAccess::permits($scope, ['updated_at' => $p->updated_at?->toIso8601String()], ['time_field' => 'updated_at'])) {
            throw new \Illuminate\Auth\Access\AuthorizationException('playlist is outside data scope');
        }
        return $this->envelope($request, $p);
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
            'items' => 'sometimes|array',
            'items.*.content_type' => 'required_with:items|in:song,album',
            'items.*.content_id' => 'required_with:items|integer|min:1',
        ]);
        $this->validateItems($data['items'] ?? []);

        $playlist = DB::transaction(function () use ($request, $data) {
            $cover = $request->hasFile('cover_art') ? $this->covers->store($request->file('cover_art')) : null;
            $p = Playlist::create([
                'title' => $data['title'],
                'artist' => $data['artist'],
                'duration_seconds' => $data['duration_seconds'],
                'audio_quality' => $data['audio_quality'],
                'owner_id' => $request->user()?->getKey(),
                'publish_state' => 'draft',
                'semantic_version' => '0.1.0',
                'cover_art_file_ref' => $cover['file_ref'] ?? null,
                'cover_art_sha256' => $cover['sha256'] ?? null,
            ]);
            foreach ($data['items'] ?? [] as $i => $item) {
                PlaylistItem::create([
                    'playlist_id' => $p->id,
                    'content_type' => $item['content_type'],
                    'content_id' => $item['content_id'],
                    'order_index' => $i,
                ]);
            }
            if (!empty($data['tags'])) {
                $tokens = $this->tags->normalize($data['tags']);
                $p->tags()->sync($this->tags->persist($tokens));
            }
            return $p;
        });
        $this->audit->record($request->user(), 'playlist.create', 'playlist', $playlist->id, $request->attributes->get('request_id'), null, $playlist->toArray());
        return $this->envelope($request, $playlist->fresh('items', 'tags'), null, 201);
    }

    public function update(Request $request, int $id)
    {
        $p = Playlist::findOrFail($id);
        $data = $request->validate([
            'title' => 'sometimes|string|min:1|max:200',
            'artist' => 'sometimes|string|min:1|max:200',
            'duration_seconds' => 'sometimes|integer|min:1|max:7200',
            'audio_quality' => ['sometimes', Rule::in(config('meridian.catalog.audio_quality'))],
            'tags' => 'sometimes|array|max:'.config('meridian.catalog.tag_max_count'),
            'tags.*' => 'string',
            'cover_art' => 'sometimes|file|max:'.((int) config('meridian.catalog.cover_art_max_bytes') / 1024),
            'items' => 'sometimes|array',
            'items.*.content_type' => 'required_with:items|in:song,album',
            'items.*.content_id' => 'required_with:items|integer|min:1',
        ]);
        if (array_key_exists('items', $data)) $this->validateItems($data['items']);
        $before = $p->toArray();

        DB::transaction(function () use ($request, $p, $data) {
            if ($request->hasFile('cover_art')) {
                $cover = $this->covers->store($request->file('cover_art'));
                $p->cover_art_file_ref = $cover['file_ref'];
                $p->cover_art_sha256 = $cover['sha256'];
            }
            foreach (['title', 'artist', 'duration_seconds', 'audio_quality'] as $f) {
                if (array_key_exists($f, $data)) $p->$f = $data[$f];
            }
            $p->semantic_version = SemVerService::bump($p->semantic_version, 'patch');
            $p->save();
            if (array_key_exists('tags', $data)) {
                $tokens = $this->tags->normalize($data['tags']);
                $p->tags()->sync($this->tags->persist($tokens));
            }
            if (array_key_exists('items', $data)) {
                PlaylistItem::where('playlist_id', $p->id)->delete();
                foreach ($data['items'] as $i => $item) {
                    PlaylistItem::create([
                        'playlist_id' => $p->id,
                        'content_type' => $item['content_type'],
                        'content_id' => $item['content_id'],
                        'order_index' => $i,
                    ]);
                }
            }
        });
        $this->audit->record($request->user(), 'playlist.update', 'playlist', $p->id, $request->attributes->get('request_id'), $before, $p->fresh()->toArray());
        return $this->envelope($request, $p->fresh('items', 'tags'));
    }

    public function publish(Request $request, int $id)
    {
        $p = Playlist::findOrFail($id);
        $before = $p->toArray();
        $this->lifecycle->transition($p, 'published', $request->user()?->getKey(), $request->input('bump', 'minor'));
        $this->audit->record($request->user(), 'playlist.publish', 'playlist', $p->id, $request->attributes->get('request_id'), $before, $p->fresh()->toArray());
        return $this->envelope($request, $p->fresh());
    }

    public function unpublish(Request $request, int $id)
    {
        $p = Playlist::findOrFail($id);
        $before = $p->toArray();
        $this->lifecycle->transition($p, 'unpublished', $request->user()?->getKey(), $request->input('bump', 'patch'));
        $this->audit->record($request->user(), 'playlist.unpublish', 'playlist', $p->id, $request->attributes->get('request_id'), $before, $p->fresh()->toArray());
        return $this->envelope($request, $p->fresh());
    }

    /**
     * Validate that every playlist item references a real song or album.
     * Rejects with 422 — playlists may not store dangling references.
     */
    private function validateItems(array $items): void
    {
        $errors = [];
        foreach ($items as $i => $item) {
            $type = $item['content_type'] ?? null;
            $cid = (int) ($item['content_id'] ?? 0);
            if (!in_array($type, ['song', 'album'], true)) {
                $errors["items.$i.content_type"] = ["invalid content_type: ".(string) $type];
                continue;
            }
            if ($type === 'song' && !Song::where('id', $cid)->exists()) {
                $errors["items.$i.content_id"] = ["song id $cid does not exist"];
            } elseif ($type === 'album' && !Album::where('id', $cid)->exists()) {
                $errors["items.$i.content_id"] = ["album id $cid does not exist"];
            }
        }
        if ($errors) throw ValidationException::withMessages($errors);
    }
}
