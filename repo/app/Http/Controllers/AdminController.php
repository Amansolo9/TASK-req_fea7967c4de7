<?php

namespace App\Http\Controllers;

use App\Models\AuditEntry;
use App\Models\BackupRun;
use App\Models\Permission;
use App\Models\Role;
use App\Models\ServiceAccount;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Auth\ServiceAccountAuthenticator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class AdminController extends Controller
{
    public function __construct(
        protected ServiceAccountAuthenticator $saAuth,
        protected AuditLogger $audit,
    ) {}

    public function createUser(Request $request)
    {
        $data = $request->validate([
            'username' => 'required|string|min:3|max:64|unique:users,username|regex:/^[a-zA-Z0-9_.\-]+$/',
            'password' => ['required', 'string', Password::min((int) config('meridian.auth.password_min_length'))],
            'role_id' => 'sometimes|integer|exists:roles,id',
        ]);
        $u = User::create([
            'username' => $data['username'],
            'password_hash' => Hash::make($data['password'], ['rounds' => 12]),
            'role_id' => $data['role_id'] ?? null,
            'status' => 'active',
        ]);
        $this->audit->record($request->user(), 'user.create', 'user', $u->id, $request->attributes->get('request_id'), null, ['id' => $u->id]);
        return $this->envelope($request, $u->only('id', 'username', 'role_id', 'status'), null, 201);
    }

    public function createServiceAccount(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:96|unique:service_accounts,name',
            'role_id' => 'sometimes|integer|exists:roles,id',
            'throttle_per_minute' => 'sometimes|integer|min:1|max:1000',
        ]);
        $sa = ServiceAccount::create([
            'name' => $data['name'],
            'status' => 'active',
            'throttle_per_minute' => $data['throttle_per_minute'] ?? config('meridian.service_accounts.default_throttle'),
            'credential_ref_encrypted' => '',
            'role_id' => $data['role_id'] ?? null,
        ]);
        $secret = $this->saAuth->rotate($sa, $request->user()?->getKey(), 'initial');
        $this->audit->record($request->user(), 'service_account.create', 'service_account', $sa->id, $request->attributes->get('request_id'), null, ['id' => $sa->id]);
        return $this->envelope($request, ['id' => $sa->id, 'name' => $sa->name, 'secret' => $secret], null, 201);
    }

    public function rotateServiceAccount(Request $request, int $id)
    {
        $sa = ServiceAccount::findOrFail($id);
        $secret = $this->saAuth->rotate($sa, $request->user()?->getKey(), $request->input('reason', 'manual rotation'));
        $this->audit->record($request->user(), 'service_account.rotate', 'service_account', $sa->id, $request->attributes->get('request_id'), null, ['rotated_at' => now()->toIso8601String()]);
        return $this->envelope($request, ['secret' => $secret]);
    }

    public function audit(Request $request)
    {
        $q = AuditEntry::query();
        foreach (['actor_id', 'resource_type', 'resource_id', 'request_id', 'action'] as $f) {
            if ($request->filled($f)) $q->where($f, $request->input($f));
        }
        return $this->envelope($request, $q->orderByDesc('id')->limit(500)->get());
    }

    public function backups(Request $request)
    {
        return $this->envelope($request, BackupRun::orderByDesc('id')->limit(50)->get());
    }

    public function permissions(Request $request)
    {
        return $this->envelope($request, ['roles' => Role::with('permissions')->get(), 'permissions' => Permission::all()]);
    }
}
