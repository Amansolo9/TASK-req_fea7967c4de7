<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SubscriptionTest extends TestCase
{
    public function test_subscription_crud_lifecycle(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);

        $tpl = $this->postJson('/api/notifications/templates', [
            'name' => 'sub_'.uniqid(), 'body_template' => 'Hi',
        ], $h)->json('data');

        $sub = $this->postJson('/api/notifications/subscriptions', [
            'template_id' => $tpl['id'], 'enabled' => true,
        ], $h)->assertStatus(201)->json('data');

        $this->getJson('/api/notifications/subscriptions', $h)->assertOk()->assertJsonFragment(['id' => $sub['id']]);

        $upd = $this->patchJson('/api/notifications/subscriptions/'.$sub['id'], ['enabled' => false], $h)->assertOk();
        $this->assertSame(false, $upd->json('data.enabled'));

        $this->deleteJson('/api/notifications/subscriptions/'.$sub['id'], [], $h)->assertOk();
        $this->getJson('/api/notifications/subscriptions', $h)->assertOk()->assertJsonMissing(['id' => $sub['id']]);
    }

    public function test_subscription_preferences_skip_unsubscribed_users(): void
    {
        ['token' => $t] = $this->makeUser();
        $h = $this->authHeaders($t);

        $r = Role::where('name', 'guest')->first();
        $rcv = User::create(['username' => 'rcv_'.uniqid(), 'password_hash' => Hash::make('Password-12345'), 'role_id' => $r->id, 'status' => 'active']);

        $tpl = $this->postJson('/api/notifications/templates', [
            'name' => 'optout_'.uniqid(), 'body_template' => 'Hi',
        ], $h)->json('data');

        // The recipient logs in and opts out.
        $rcvT = $this->postJson('/api/auth/login', ['username' => $rcv->username, 'password' => 'Password-12345'])->json('data.access_token');
        $this->postJson('/api/notifications/subscriptions', ['template_id' => $tpl['id'], 'enabled' => false], $this->authHeaders($rcvT))->assertStatus(201);

        // Admin sends with respect_subscriptions=true (default); recipient should be skipped.
        $sent = $this->postJson('/api/notifications/send', [
            'template_id' => $tpl['id'], 'recipient_user_ids' => [$rcv->id],
        ], $h)->assertOk();
        $this->assertSame(0, $sent->json('data.delivered'));
        $this->assertSame(0, Notification::where('recipient_user_id', $rcv->id)->count());

        // With respect_subscriptions=false the send goes through anyway.
        $sent2 = $this->postJson('/api/notifications/send', [
            'template_id' => $tpl['id'], 'recipient_user_ids' => [$rcv->id], 'respect_subscriptions' => false,
        ], $h)->assertOk();
        $this->assertSame(1, $sent2->json('data.delivered'));
    }

    public function test_user_cannot_modify_other_users_subscription(): void
    {
        ['token' => $t1, 'user' => $u1] = $this->makeUser();
        $tpl = $this->postJson('/api/notifications/templates', ['name' => 'x_'.uniqid(), 'body_template' => 'b'], $this->authHeaders($t1))->json('data');
        $sub = $this->postJson('/api/notifications/subscriptions', ['template_id' => $tpl['id']], $this->authHeaders($t1))->json('data');

        ['token' => $t2] = $this->makeUser();
        $this->patchJson('/api/notifications/subscriptions/'.$sub['id'], ['enabled' => false], $this->authHeaders($t2))->assertStatus(403);
        $this->deleteJson('/api/notifications/subscriptions/'.$sub['id'], [], $this->authHeaders($t2))->assertStatus(403);
    }
}
