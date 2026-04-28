<?php

namespace App\Http\Controllers;

use App\Models\DisciplinaryRecord;
use App\Models\DisciplinaryType;
use App\Services\AuditLogger;
use App\Services\Discipline\DisciplineService;
use App\Services\ScopedAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DisciplineController extends Controller
{
    public function __construct(protected DisciplineService $svc, protected AuditLogger $audit) {}

    public function types(Request $request)
    {
        return $this->envelope($request, DisciplinaryType::orderBy('id')->get());
    }

    public function createType(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:96|unique:disciplinary_types,name',
            'category' => 'required|in:reward,penalty',
            'default_expiration_days' => 'sometimes|integer|min:1|max:3650',
            'active_flag' => 'sometimes|boolean',
        ]);
        $type = DisciplinaryType::create($data + ['default_expiration_days' => $data['default_expiration_days'] ?? config('meridian.discipline.default_expiration_days')]);
        return $this->envelope($request, $type, null, 201);
    }

    public function index(Request $request)
    {
        $q = DisciplinaryRecord::query()->with('type');
        if ($request->filled('subject_user_id')) $q->where('subject_user_id', (int) $request->input('subject_user_id'));
        if ($request->filled('status')) $q->where('status', $request->string('status'));
        if ($request->filled('category')) {
            $q->whereHas('type', fn ($t) => $t->where('category', $request->string('category')));
        }
        ScopedAccess::applyTo($q, ScopedAccess::fromRequest($request), [
            'subject_field' => 'subject_user_id',
            'time_field' => 'created_at',
        ]);
        return $this->envelope($request, $q->orderByDesc('id')->limit(200)->get());
    }

    public function show(Request $request, int $id)
    {
        $rec = DisciplinaryRecord::with('type', 'history')->findOrFail($id);
        $scope = ScopedAccess::fromRequest($request);
        if (!ScopedAccess::permits($scope, [
            'subject_user_id' => $rec->subject_user_id,
            'created_at' => $rec->created_at?->toIso8601String(),
        ], ['subject_field' => 'subject_user_id', 'time_field' => 'created_at'])) {
            throw new AuthorizationException('record is outside data scope');
        }
        return $this->envelope($request, $rec);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'subject_user_id' => 'required|integer|exists:users,id',
            'type_id' => 'required|integer|exists:disciplinary_types,id',
            'leader_profile_id' => 'sometimes|integer',
            'evaluation_cycle_id' => 'sometimes|integer',
            'reason' => 'sometimes|string|max:2000',
            'expires_in_days' => 'sometimes|integer|min:1|max:3650',
        ]);
        $scope = ScopedAccess::fromRequest($request);
        if (!ScopedAccess::permits($scope, ['subject_user_id' => $data['subject_user_id']], [
            'subject_field' => 'subject_user_id',
        ])) {
            throw new AuthorizationException('subject is outside data scope');
        }
        $rec = $this->svc->create($data, $request->user()?->getKey());
        $this->audit->record($request->user(), 'discipline.create', 'discipline_record', $rec->id, $request->attributes->get('request_id'), null, $rec->toArray());
        return $this->envelope($request, $rec, null, 201);
    }

    public function transition(Request $request, int $id)
    {
        $data = $request->validate([
            'status' => 'required|in:active,appealed,cleared,expired,rejected',
            'reason' => 'sometimes|string|max:2000',
        ]);
        $rec = DisciplinaryRecord::findOrFail($id);
        $scope = ScopedAccess::fromRequest($request);
        if (!ScopedAccess::permits($scope, [
            'subject_user_id' => $rec->subject_user_id,
            'created_at' => $rec->created_at?->toIso8601String(),
        ], ['subject_field' => 'subject_user_id', 'time_field' => 'created_at'])) {
            throw new AuthorizationException('record is outside data scope');
        }
        $before = $rec->toArray();
        $this->svc->transition($rec, $data['status'], $request->user()?->getKey(), $data['reason'] ?? null);
        $this->audit->record($request->user(), 'discipline.transition', 'discipline_record', $rec->id, $request->attributes->get('request_id'), $before, $rec->fresh()->toArray());
        return $this->envelope($request, $rec->fresh());
    }

    public function stats(Request $request)
    {
        $from = $request->input('from');
        $to = $request->input('to');
        $category = $request->input('category');
        $status = $request->input('status');

        $q = DB::table('disciplinary_records')
            ->join('disciplinary_types', 'disciplinary_types.id', '=', 'disciplinary_records.type_id')
            ->leftJoin('users', 'users.id', '=', 'disciplinary_records.subject_user_id')
            ->leftJoin('roles', 'roles.id', '=', 'users.role_id');

        if ($from) $q->where('disciplinary_records.created_at', '>=', $from);
        if ($to) $q->where('disciplinary_records.created_at', '<=', $to);
        if ($category) $q->where('disciplinary_types.category', $category);
        if ($status) $q->where('disciplinary_records.status', $status);

        $scope = ScopedAccess::fromRequest($request);
        $subjects = $scope['subject'] ?? [];
        if (!empty($subjects)) $q->whereIn('disciplinary_records.subject_user_id', $subjects);

        $rows = (clone $q)
            ->groupBy('roles.name', 'disciplinary_types.category', 'disciplinary_records.status')
            ->orderBy('roles.name')
            ->orderBy('disciplinary_types.category')
            ->orderBy('disciplinary_records.status')
            ->selectRaw('roles.name as role, disciplinary_types.category as category, disciplinary_records.status as status, COUNT(*) as count')
            ->get();

        // Records whose subject has no resolvable role land in the documented
        // 'unknown' bucket so reporting consumers can still account for them.
        $groups = $rows->map(fn ($r) => [
            'role' => $r->role ?? 'unknown',
            'category' => $r->category,
            'status' => $r->status,
            'count' => (int) $r->count,
        ])->values();

        // Keep the legacy `by_category_status` aggregation for backward
        // compatibility with existing report/export consumers.
        $byCategory = (clone $q)
            ->groupBy('disciplinary_types.category', 'disciplinary_records.status')
            ->selectRaw('disciplinary_types.category, disciplinary_records.status, COUNT(*) as count')
            ->get();

        return $this->envelope($request, [
            'period' => ['from' => $from, 'to' => $to],
            'groups' => $groups,
            'by_category_status' => $byCategory,
        ]);
    }
}
