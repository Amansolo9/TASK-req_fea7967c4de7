<?php

namespace App\Services\Results;

use App\Models\ResultImportBatch;
use App\Models\ResultImportRow;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class CsvImportService
{
    public function __construct(protected ResultEntryService $entryService) {}

    public function import(UploadedFile $file, ?int $createdBy): ResultImportBatch
    {
        $batch = ResultImportBatch::create([
            'created_by' => $createdBy,
            'filename' => $file->getClientOriginalName(),
            'status' => 'processing',
            'row_count' => 0,
        ]);

        $fh = fopen($file->getRealPath(), 'r');
        $header = fgetcsv($fh);
        if (!$header) {
            $batch->status = 'failed';
            $batch->save();
            return $batch;
        }
        $idx = 0;
        $accepted = 0;
        while (($row = fgetcsv($fh)) !== false) {
            $idx++;
            $payload = array_combine($header, $row) ?: [];
            try {
                $this->entryService->ingest([
                    'subject_type' => $payload['subject_type'] ?? '',
                    'subject_id' => (int) ($payload['subject_id'] ?? 0),
                    'code' => $payload['code'] ?? '',
                    'value_raw' => $payload['value'] ?? '',
                    'unit' => $payload['unit'] ?? null,
                    'reference_range' => $payload['reference_range'] ?? null,
                    'observed_at' => $payload['observed_at'] ?? now()->toIso8601String(),
                ], 'csv_import', $createdBy);
                ResultImportRow::create([
                    'batch_id' => $batch->id,
                    'row_index' => $idx,
                    'raw_payload' => $payload,
                    'validation_errors' => null,
                    'accepted_flag' => true,
                ]);
                $accepted++;
            } catch (\Throwable $e) {
                ResultImportRow::create([
                    'batch_id' => $batch->id,
                    'row_index' => $idx,
                    'raw_payload' => $payload,
                    'validation_errors' => ['error' => $e->getMessage()],
                    'accepted_flag' => false,
                ]);
            }
        }
        fclose($fh);

        $batch->row_count = $idx;
        $batch->status = 'completed';
        $batch->save();
        return $batch;
    }
}
