<?php

namespace App\Http\Controllers;

use App\Models\BehaviorEvent;
use App\Models\DisciplinaryRecord;
use App\Models\ExportRun;
use App\Models\Notification;
use App\Services\ScopedAccess;
use App\Support\FieldMasker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ExportController extends Controller
{
    public function __construct(protected FieldMasker $masker) {}

    public function run(Request $request)
    {
        $data = $request->validate([
            'export_type' => 'required|in:behavior_timeline,notifications,discipline',
            'from' => 'sometimes|date',
            'to' => 'sometimes|date',
        ]);
        $run = ExportRun::create([
            'export_type' => $data['export_type'],
            'initiated_by' => $request->user()?->getKey(),
            'request_id' => $request->attributes->get('request_id'),
            'status' => 'running',
            'parameters' => $data,
        ]);

        $scope = ScopedAccess::fromRequest($request);

        $rows = match ($data['export_type']) {
            'behavior_timeline' => (function () use ($data, $scope) {
                $q = BehaviorEvent::query();
                if ($v = $data['from'] ?? null) $q->where('created_at', '>=', $v);
                if ($v = $data['to'] ?? null) $q->where('created_at', '<=', $v);
                ScopedAccess::applyTo($q, $scope, ['subject_field' => 'user_id', 'time_field' => 'created_at']);
                return $q->orderBy('created_at')->limit(100000)->get()->toArray();
            })(),
            'notifications' => (function () use ($data, $scope) {
                $q = Notification::query();
                if ($v = $data['from'] ?? null) $q->where('created_at', '>=', $v);
                ScopedAccess::applyTo($q, $scope, ['subject_field' => 'recipient_user_id', 'time_field' => 'created_at']);
                return $q->orderBy('id')->limit(100000)->get()->toArray();
            })(),
            'discipline' => (function () use ($data, $scope) {
                $q = DisciplinaryRecord::query();
                if ($v = $data['from'] ?? null) $q->where('created_at', '>=', $v);
                ScopedAccess::applyTo($q, $scope, ['subject_field' => 'subject_user_id', 'time_field' => 'created_at']);
                return $q->orderBy('id')->limit(100000)->get()->toArray();
            })(),
        };

        $masked = $this->masker->maskArray($rows);
        $filename = 'exports/'.$run->export_type.'-'.$run->id.'.json';
        Storage::disk('local')->put($filename, json_encode($masked, JSON_UNESCAPED_SLASHES));

        $run->status = 'completed';
        $run->file_path = $filename;
        $run->save();

        return $this->envelope($request, $run);
    }
}
