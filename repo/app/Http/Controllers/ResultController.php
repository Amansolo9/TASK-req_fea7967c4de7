<?php

namespace App\Http\Controllers;

use App\Models\ResultEntry;
use App\Models\ResultSubject;
use App\Services\AuditLogger;
use App\Services\Results\CsvImportService;
use App\Services\Results\ResultEntryService;
use App\Services\ScopedAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;

class ResultController extends Controller
{
    public function __construct(
        protected ResultEntryService $svc,
        protected CsvImportService $csv,
        protected AuditLogger $audit,
    ) {}

    public function store(Request $request)
    {
        $data = $request->validate([
            'subject_type' => 'required|string|max:32',
            'subject_id' => 'required|integer|min:1',
            'code' => 'required|string|max:64',
            'value_raw' => 'required',
            'unit' => 'sometimes|nullable|string|max:32',
            'reference_range' => 'sometimes|nullable|string|max:64',
            'observed_at' => 'required|date',
        ]);

        // scope: cannot create results for an out-of-scope subject
        $scope = ScopedAccess::fromRequest($request);
        if (!ScopedAccess::permits($scope, ['subject_id' => $data['subject_id'], 'observed_at' => $data['observed_at']], [
            'subject_field' => 'subject_id', 'time_field' => 'observed_at',
        ])) {
            throw new AuthorizationException('subject is outside data scope');
        }

        $method = $request->header('X-Integration-Source') === 'rest' ? 'rest_integration' : 'manual';
        $entry = $this->svc->ingest($data, $method, $request->user()?->getKey());
        $this->audit->record($request->user(), 'result.ingest', 'result_entry', $entry->id, $request->attributes->get('request_id'), null, $entry->toArray());
        return $this->envelope($request, $entry, null, 201);
    }

    public function index(Request $request)
    {
        $q = ResultEntry::query()->join('result_subjects', 'result_subjects.id', '=', 'result_entries.subject_ref_id');
        foreach (['code', 'state', 'normalized_unit'] as $f) {
            if ($request->filled($f)) $q->where("result_entries.$f", $request->input($f));
        }
        $scope = ScopedAccess::fromRequest($request);
        ScopedAccess::applyTo($q, $scope, [
            'subject_field' => 'result_subjects.subject_id',
            'time_field' => 'result_entries.observed_at',
        ]);
        return $this->envelope($request, $q->select('result_entries.*')->orderByDesc('result_entries.observed_at')->orderByDesc('result_entries.id')->limit(200)->get());
    }

    public function show(Request $request, int $id)
    {
        $entry = ResultEntry::with('outlierFlag')->findOrFail($id);
        $subject = ResultSubject::find($entry->subject_ref_id);
        $scope = ScopedAccess::fromRequest($request);
        if (!ScopedAccess::permits($scope, [
            'subject_id' => $subject?->subject_id,
            'observed_at' => $entry->observed_at?->toIso8601String(),
        ], ['subject_field' => 'subject_id', 'time_field' => 'observed_at'])) {
            throw new AuthorizationException('result entry is outside data scope');
        }
        return $this->envelope($request, $entry);
    }

    public function importCsv(Request $request)
    {
        $request->validate(['file' => 'required|file|mimetypes:text/csv,text/plain']);
        $batch = $this->csv->import($request->file('file'), $request->user()?->getKey());
        return $this->envelope($request, $batch->load('rows'), null, 201);
    }

    public function review(Request $request, int $id)
    {
        $data = $request->validate([
            'approve' => 'required|boolean',
            'note' => 'sometimes|string|max:2000',
        ]);
        $entry = ResultEntry::findOrFail($id);

        $subject = ResultSubject::find($entry->subject_ref_id);
        $scope = ScopedAccess::fromRequest($request);
        if (!ScopedAccess::permits($scope, [
            'subject_id' => $subject?->subject_id,
            'observed_at' => $entry->observed_at?->toIso8601String(),
        ], ['subject_field' => 'subject_id', 'time_field' => 'observed_at'])) {
            throw new AuthorizationException('result entry is outside data scope');
        }

        $before = $entry->toArray();
        $this->svc->reviewerSignOff($entry, $request->user()->getKey(), (bool) $data['approve'], $data['note'] ?? null);
        $this->audit->record($request->user(), 'result.review', 'result_entry', $entry->id, $request->attributes->get('request_id'), $before, $entry->fresh()->toArray());
        return $this->envelope($request, $entry->fresh());
    }
}
