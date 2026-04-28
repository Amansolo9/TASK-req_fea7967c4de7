<?php

namespace App\Http\Controllers;

use App\Models\Notification;
use App\Models\NotificationSubscription;
use App\Models\NotificationTemplate;
use App\Services\Notifications\NotificationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function __construct(protected NotificationService $svc) {}

    public function templates(Request $request)
    {
        return $this->envelope($request, NotificationTemplate::orderBy('id')->get());
    }

    public function createTemplate(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:96|unique:notification_templates,name',
            'body_template' => 'required|string|max:4000',
            'variable_schema' => 'sometimes|array',
            'active_flag' => 'sometimes|boolean',
        ]);
        $tpl = NotificationTemplate::create($data + ['active_flag' => $data['active_flag'] ?? true]);
        return $this->envelope($request, $tpl, null, 201);
    }

    public function send(Request $request)
    {
        $data = $request->validate([
            'template_id' => 'required|integer|exists:notification_templates,id',
            'recipient_user_ids' => 'required|array|min:1|max:'.(int) config('meridian.notifications.recipient_cap'),
            'recipient_user_ids.*' => 'integer|exists:users,id',
            'variables' => 'sometimes|array',
            'respect_subscriptions' => 'sometimes|boolean',
        ]);
        $result = $this->svc->send(
            $data['template_id'],
            $data['recipient_user_ids'],
            $data['variables'] ?? [],
            $request->user()?->getKey(),
            (bool) ($data['respect_subscriptions'] ?? true)
        );
        return $this->envelope($request, $result);
    }

    public function inbox(Request $request)
    {
        $uid = $request->user()->getKey();
        $rows = Notification::where('recipient_user_id', $uid)
            ->orderByDesc('id')
            ->limit(min(200, (int) $request->input('limit', 50)))
            ->get();
        return $this->envelope($request, $rows);
    }

    public function markRead(Request $request, int $id)
    {
        $notif = Notification::findOrFail($id);
        if ($notif->recipient_user_id !== $request->user()->getKey()) {
            throw new AuthorizationException('only the recipient may mark this notification read');
        }
        $ok = $this->svc->markRead($id, $request->user()->getKey());
        return $this->envelope($request, ['ok' => $ok]);
    }

    // ---- Subscriptions / Task Center ----

    public function listSubscriptions(Request $request)
    {
        $rows = NotificationSubscription::where('user_id', $request->user()->getKey())->orderBy('id')->get();
        return $this->envelope($request, $rows);
    }

    public function createSubscription(Request $request)
    {
        $data = $request->validate([
            'template_id' => 'required|integer|exists:notification_templates,id',
            'enabled' => 'sometimes|boolean',
            'preferences' => 'sometimes|array',
        ]);
        $sub = NotificationSubscription::updateOrCreate(
            ['user_id' => $request->user()->getKey(), 'template_id' => $data['template_id']],
            ['enabled' => $data['enabled'] ?? true, 'preferences' => $data['preferences'] ?? null]
        );
        return $this->envelope($request, $sub, null, 201);
    }

    public function updateSubscription(Request $request, int $id)
    {
        $sub = NotificationSubscription::findOrFail($id);
        if ($sub->user_id !== $request->user()->getKey()) {
            throw new AuthorizationException('only the owner may modify this subscription');
        }
        $data = $request->validate([
            'enabled' => 'sometimes|boolean',
            'preferences' => 'sometimes|array',
        ]);
        $sub->fill($data)->save();
        return $this->envelope($request, $sub);
    }

    public function deleteSubscription(Request $request, int $id)
    {
        $sub = NotificationSubscription::findOrFail($id);
        if ($sub->user_id !== $request->user()->getKey()) {
            throw new AuthorizationException('only the owner may delete this subscription');
        }
        $sub->delete();
        return $this->envelope($request, ['ok' => true]);
    }
}
