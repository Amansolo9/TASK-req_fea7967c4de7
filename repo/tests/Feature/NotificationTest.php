<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    public function test_template_send_inbox_read(): void
    {
        ['token' => $t, 'user' => $admin] = $this->makeUser();
        $h = $this->authHeaders($t);

        // Create another user to receive
        $r = Role::where('name', 'guest')->first();
        $rcv = User::create(['username' => 'rcv', 'password_hash' => Hash::make('Password-12345'), 'role_id' => $r->id, 'status' => 'active']);

        $tpl = $this->postJson('/api/notifications/templates', [
            'name' => 'hello',
            'body_template' => 'Hi {{username}}!',
            'variable_schema' => ['username' => 'string'],
        ], $h)->assertStatus(201);

        $tplId = $tpl->json('data.id');
        $send = $this->postJson('/api/notifications/send', [
            'template_id' => $tplId,
            'recipient_user_ids' => [$rcv->id],
            'variables' => ['username' => 'rcv'],
        ], $h)->assertOk();
        $this->assertSame(1, $send->json('data.delivered'));

        // Login as recipient and check inbox
        $login = $this->postJson('/api/auth/login', ['username' => 'rcv', 'password' => 'Password-12345'])->assertOk();
        $rcvToken = $login->json('data.access_token');
        $inbox = $this->getJson('/api/notifications/inbox', $this->authHeaders($rcvToken))->assertOk();
        $notifId = $inbox->json('data.0.id');
        $this->assertStringContainsString('Hi rcv!', $inbox->json('data.0.rendered_body'));

        $this->postJson("/api/notifications/$notifId/read", [], $this->authHeaders($rcvToken))->assertOk()->assertJsonPath('data.ok', true);
    }

    public function test_frequency_limit_enforced(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);
        $r = Role::where('name', 'guest')->first();
        $rcv = User::create(['username' => 'limit', 'password_hash' => Hash::make('Password-12345'), 'role_id' => $r->id, 'status' => 'active']);
        $tpl = $this->postJson('/api/notifications/templates', ['name' => 'spam', 'body_template' => 'x'], $h)->json('data.id');

        $perHour = (int) config('meridian.notifications.frequency_per_hour');
        for ($i = 0; $i < $perHour + 2; $i++) {
            $this->postJson('/api/notifications/send', ['template_id' => $tpl, 'recipient_user_ids' => [$rcv->id]], $h);
        }
        $totalDelivered = \App\Models\Notification::where('recipient_user_id', $rcv->id)->count();
        $this->assertSame($perHour, $totalDelivered);
    }

    public function test_recipient_cap_enforced(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);
        $tpl = $this->postJson('/api/notifications/templates', ['name' => 'cap', 'body_template' => 'x'], $h)->json('data.id');
        $cap = (int) config('meridian.notifications.recipient_cap');
        $tooMany = range(1, $cap + 1);
        $this->postJson('/api/notifications/send', ['template_id' => $tpl, 'recipient_user_ids' => $tooMany], $h)->assertStatus(422);
    }
}
