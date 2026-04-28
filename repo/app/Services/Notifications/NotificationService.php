<?php

namespace App\Services\Notifications;

use App\Models\Notification;
use App\Models\NotificationFrequencyCounter;
use App\Models\NotificationReceipt;
use App\Models\NotificationRun;
use App\Models\NotificationTemplate;
use Illuminate\Support\Facades\DB;

class NotificationService
{
    public function send(int $templateId, array $recipientUserIds, array $variables, ?int $initiatedBy, bool $respectSubscriptions = true): array
    {
        $template = NotificationTemplate::where('id', $templateId)->where('active_flag', true)->firstOrFail();
        $cap = (int) config('meridian.notifications.recipient_cap');
        $perHour = (int) config('meridian.notifications.frequency_per_hour');

        $recipientUserIds = array_values(array_unique($recipientUserIds));
        $count = count($recipientUserIds);
        if ($count > $cap) {
            throw new \App\Exceptions\DomainValidationException(
                'NOTIFICATION_RECIPIENT_CAP_EXCEEDED',
                "recipient count {$count} exceeds cap of {$cap}",
                ['cap' => $cap, 'count' => $count]
            );
        }

        // Filter unsubscribed recipients (default: subscribed unless an explicit
        // disabled subscription row exists). Caller can opt out via $respectSubscriptions=false.
        if ($respectSubscriptions) {
            $disabled = DB::table('notification_subscriptions')
                ->where('template_id', $templateId)
                ->whereIn('user_id', $recipientUserIds)
                ->where('enabled', false)
                ->pluck('user_id')->all();
            if (!empty($disabled)) {
                $recipientUserIds = array_values(array_diff($recipientUserIds, $disabled));
            }
        }

        $body = $this->render($template->body_template, $variables);
        $hourBucket = now()->format('YmdH');

        return DB::transaction(function () use ($template, $recipientUserIds, $body, $perHour, $hourBucket, $initiatedBy) {
            $run = NotificationRun::create([
                'template_id' => $template->id,
                'initiated_by' => $initiatedBy,
                'recipient_count' => count($recipientUserIds),
                'status' => 'processing',
            ]);

            $delivered = 0;
            $skipped = [];

            foreach ($recipientUserIds as $uid) {
                $row = DB::table('notification_frequency_counters')
                    ->where('user_id', $uid)
                    ->where('template_id', $template->id)
                    ->where('hour_bucket', $hourBucket)
                    ->lockForUpdate()
                    ->first();
                $current = $row ? (int) $row->send_count : 0;
                if ($current >= $perHour) {
                    $skipped[] = ['user_id' => $uid, 'reason' => 'frequency_limit'];
                    continue;
                }

                $notif = Notification::create([
                    'run_id' => $run->id,
                    'recipient_user_id' => $uid,
                    'template_id' => $template->id,
                    'rendered_body' => $body,
                    'delivery_state' => 'delivered',
                    'created_at' => now(),
                ]);

                DB::table('notification_receipts')->insert([
                    'notification_id' => $notif->id,
                    'recipient_user_id' => $uid,
                    'delivered_at' => now(),
                    'read_at' => null,
                ]);

                if ($row) {
                    DB::table('notification_frequency_counters')
                        ->where('user_id', $uid)
                        ->where('template_id', $template->id)
                        ->where('hour_bucket', $hourBucket)
                        ->increment('send_count');
                } else {
                    DB::table('notification_frequency_counters')->insert([
                        'user_id' => $uid,
                        'template_id' => $template->id,
                        'hour_bucket' => $hourBucket,
                        'send_count' => 1,
                    ]);
                }
                $delivered++;
            }

            $run->status = 'completed';
            $run->save();

            return ['run_id' => $run->id, 'delivered' => $delivered, 'skipped' => $skipped];
        });
    }

    public function markRead(int $notificationId, int $userId): bool
    {
        $rows = DB::table('notification_receipts')
            ->where('notification_id', $notificationId)
            ->where('recipient_user_id', $userId)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
        return $rows > 0;
    }

    private function render(string $template, array $vars): string
    {
        return preg_replace_callback('/\{\{\s*([a-zA-Z_][a-zA-Z0-9_]*)\s*\}\}/', function ($m) use ($vars) {
            return (string) ($vars[$m[1]] ?? '');
        }, $template);
    }
}
