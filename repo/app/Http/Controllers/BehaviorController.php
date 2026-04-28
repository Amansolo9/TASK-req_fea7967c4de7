<?php

namespace App\Http\Controllers;

use App\Models\BehaviorEvent;
use App\Services\Behavior\BehaviorIngestService;
use App\Services\Behavior\PreferenceModelService;
use App\Services\Behavior\RecommendationService;
use Illuminate\Http\Request;

class BehaviorController extends Controller
{
    public function __construct(
        protected BehaviorIngestService $ingest,
        protected PreferenceModelService $prefs,
        protected RecommendationService $recs,
    ) {}

    public function ingest(Request $request)
    {
        $data = $request->validate([
            'event_type' => 'required|in:'.implode(',', config('meridian.behavior.event_types')),
            'target_type' => 'sometimes|string|max:16',
            'target_id' => 'sometimes|integer|min:1',
            'payload' => 'sometimes|array',
        ]);
        $userId = $request->user()->getKey();
        $result = $this->ingest->ingest(
            $userId,
            $data['event_type'],
            $data['target_type'] ?? null,
            $data['target_id'] ?? null,
            $data['payload'] ?? null
        );
        return $this->envelope($request, $result, null, $result['accepted'] ? 202 : 200);
    }

    public function timeline(Request $request)
    {
        // Default: own timeline. Admins/analysts may pass user_id but only within scope.
        $targetUserId = (int) ($request->input('user_id') ?? $request->user()->getKey());
        $scope = \App\Services\ScopedAccess::fromRequest($request);
        if ($targetUserId !== (int) $request->user()->getKey()) {
            if (!\App\Services\ScopedAccess::permits($scope, ['user_id' => $targetUserId], ['subject_field' => 'user_id'])) {
                throw new \Illuminate\Auth\Access\AuthorizationException('user_id outside data scope');
            }
        }
        $events = BehaviorEvent::where('user_id', $targetUserId)
            ->orderByDesc('created_at')->orderByDesc('id')
            ->limit(min(200, (int) $request->input('limit', 50)))
            ->get();
        return $this->envelope($request, $events);
    }

    public function recompute(Request $request)
    {
        $this->prefs->recompute($request->user()->getKey());
        return $this->envelope($request, ['ok' => true]);
    }

    public function recommendations(Request $request)
    {
        $uid = $request->user()->getKey();
        $limit = min(50, (int) $request->input('limit', 20));
        return $this->envelope($request, $this->recs->recommendFor($uid, $limit));
    }
}
