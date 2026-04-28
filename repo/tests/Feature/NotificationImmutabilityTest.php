<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class NotificationImmutabilityTest extends TestCase
{
    public function test_notification_event_row_cannot_be_updated(): void
    {
        ['token' => $t, 'user' => $u] = $this->makeUser();
        $h = $this->authHeaders($t);

        $r = Role::where('name', 'guest')->first();
        $rcv = User::create(['username' => 'imm_'.uniqid(), 'password_hash' => Hash::make('Password-12345'), 'role_id' => $r->id, 'status' => 'active']);

        $tpl = $this->postJson('/api/notifications/templates', ['name' => 'imm_'.uniqid(), 'body_template' => 'x'], $h)->json('data');
        $this->postJson('/api/notifications/send', ['template_id' => $tpl['id'], 'recipient_user_ids' => [$rcv->id]], $h)->assertOk();

        $notif = Notification::where('recipient_user_id', $rcv->id)->first();
        $this->assertNotNull($notif);

        $this->expectException(\RuntimeException::class);
        $notif->rendered_body = 'mutated';
        $notif->save();
    }

    public function test_notification_cannot_be_deleted(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);
        $r = Role::where('name', 'guest')->first();
        $rcv = User::create(['username' => 'del_'.uniqid(), 'password_hash' => Hash::make('Password-12345'), 'role_id' => $r->id, 'status' => 'active']);
        $tpl = $this->postJson('/api/notifications/templates', ['name' => 'del_'.uniqid(), 'body_template' => 'x'], $h)->json('data');
        $this->postJson('/api/notifications/send', ['template_id' => $tpl['id'], 'recipient_user_ids' => [$rcv->id]], $h);
        $notif = Notification::where('recipient_user_id', $rcv->id)->first();
        $this->expectException(\RuntimeException::class);
        $notif->delete();
    }

    public function test_user_cannot_mark_other_users_notification_as_read(): void
    {
        ['token' => $admin] = $this->makeUser();
        $h = $this->authHeaders($admin);
        $r = Role::where('name', 'guest')->first();
        $rcv = User::create(['username' => 'rcv_'.uniqid(), 'password_hash' => Hash::make('Password-12345'), 'role_id' => $r->id, 'status' => 'active']);
        $tpl = $this->postJson('/api/notifications/templates', ['name' => 'cross_'.uniqid(), 'body_template' => 'x'], $h)->json('data');
        $this->postJson('/api/notifications/send', ['template_id' => $tpl['id'], 'recipient_user_ids' => [$rcv->id]], $h);
        $notif = Notification::where('recipient_user_id', $rcv->id)->first();

        // admin (not the recipient) tries to mark as read
        $this->postJson('/api/notifications/'.$notif->id.'/read', [], $h)->assertStatus(403);
    }
}
