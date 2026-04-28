<?php

namespace App\Services\Results;

use App\Models\ResultEntry;
use App\Models\ResultReview;
use App\Models\ResultSubject;
use Illuminate\Support\Facades\DB;

class ResultEntryService
{
    public function __construct(
        protected UnitNormalizer $units,
        protected OutlierDetector $outliers,
    ) {}

    private const ALLOWED = [
        'drafted' => ['validated', 'rejected'],
        'validated' => ['flagged_outlier', 'finalized'],
        'flagged_outlier' => ['under_review', 'rejected'],
        'under_review' => ['finalized', 'rejected'],
        'finalized' => [],
        'rejected' => ['drafted', 'archived'],
        'archived' => [],
    ];

    public function ingest(array $data, string $entryMethod, ?int $createdBy): ResultEntry
    {
        $this->validateBusinessRules($data);

        $subject = ResultSubject::firstOrCreate([
            'subject_type' => $data['subject_type'],
            'subject_id' => $data['subject_id'],
        ]);

        [$normUnit, $normValue] = array_values($this->units->normalize($data['unit'] ?? null, $data['value_raw']));

        return DB::transaction(function () use ($data, $entryMethod, $createdBy, $subject, $normUnit, $normValue) {
            $entry = ResultEntry::create([
                'subject_ref_id' => $subject->id,
                'code' => $data['code'],
                'value_raw' => (string) $data['value_raw'],
                'normalized_value' => $normValue,
                'unit' => $data['unit'] ?? null,
                'normalized_unit' => $normUnit,
                'reference_range' => $data['reference_range'] ?? null,
                'observed_at' => $data['observed_at'],
                'created_by' => $createdBy,
                'entry_method' => $entryMethod,
                'state' => 'drafted',
            ]);

            // Auto-validate based on logical/range checks.
            $rangeOk = $this->withinRange($entry);
            $entry->state = $rangeOk ? 'validated' : 'rejected';
            $entry->save();

            if ($entry->state === 'validated') {
                $flag = $this->outliers->evaluate($entry);
                if ($flag) {
                    $entry->state = 'flagged_outlier';
                    $entry->save();
                    ResultReview::create([
                        'result_entry_id' => $entry->id,
                        'reviewer_id' => null,
                        'review_state' => 'pending',
                    ]);
                }
            }
            return $entry;
        });
    }

    public function transition(ResultEntry $entry, string $newState, ?int $actorId): ResultEntry
    {
        $allowed = self::ALLOWED[$entry->state] ?? [];
        if (!in_array($newState, $allowed, true)) {
            throw new \DomainException("invalid transition {$entry->state} -> $newState");
        }
        if ($entry->state === 'flagged_outlier' && $newState === 'under_review') {
            // ok
        }
        $entry->state = $newState;
        $entry->save();
        return $entry;
    }

    public function reviewerSignOff(ResultEntry $entry, int $reviewerId, bool $approve, ?string $note = null): ResultEntry
    {
        if (!in_array($entry->state, ['flagged_outlier', 'under_review'], true)) {
            throw new \DomainException('entry is not pending review');
        }
        return DB::transaction(function () use ($entry, $reviewerId, $approve, $note) {
            $review = $entry->review ?: ResultReview::create([
                'result_entry_id' => $entry->id,
                'reviewer_id' => $reviewerId,
                'review_state' => 'pending',
            ]);
            $review->reviewer_id = $reviewerId;
            $review->review_state = $approve ? 'approved' : 'rejected';
            $review->review_note = $note;
            $review->signed_off_at = now();
            $review->save();

            if ($entry->state === 'flagged_outlier') {
                $entry->state = 'under_review';
                $entry->save();
            }
            $entry->state = $approve ? 'finalized' : 'rejected';
            $entry->save();
            return $entry;
        });
    }

    private function validateBusinessRules(array $data): void
    {
        $observed = \Carbon\Carbon::parse($data['observed_at']);
        $grace = (int) config('meridian.results.observed_future_grace_seconds');
        if ($observed->gt(now()->addSeconds($grace))) {
            throw new \App\Exceptions\DomainValidationException(
                'RESULT_OBSERVED_AT_TOO_FAR_IN_FUTURE',
                'observed_at cannot be in the future by more than '.$grace.' seconds',
                ['observed_at' => $data['observed_at'], 'grace_seconds' => $grace]
            );
        }
    }

    private function withinRange(ResultEntry $entry): bool
    {
        if (!$entry->reference_range || $entry->normalized_value === null) {
            return true; // no range provided -> not failing range check
        }
        // Accept formats "low-high" or "<=N" or ">=N"
        $r = trim($entry->reference_range);
        if (preg_match('/^(-?\d+(?:\.\d+)?)\s*-\s*(-?\d+(?:\.\d+)?)$/', $r, $m)) {
            return $entry->normalized_value >= (float) $m[1] && $entry->normalized_value <= (float) $m[2];
        }
        if (preg_match('/^<=\s*(-?\d+(?:\.\d+)?)$/', $r, $m)) {
            return $entry->normalized_value <= (float) $m[1];
        }
        if (preg_match('/^>=\s*(-?\d+(?:\.\d+)?)$/', $r, $m)) {
            return $entry->normalized_value >= (float) $m[1];
        }
        return true;  // unknown range format treated as informational
    }
}
