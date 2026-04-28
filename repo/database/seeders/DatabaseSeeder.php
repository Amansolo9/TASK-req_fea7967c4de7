<?php

namespace Database\Seeders;

use App\Models\NotificationTemplate;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $perms = [
            'admin.all', 'catalog.create', 'catalog.update', 'catalog.publish', 'catalog.search',
            'behavior.ingest', 'behavior.analytics.view',
            'notifications.template.manage', 'notifications.send', 'notifications.read',
            'discipline.manage', 'discipline.review',
            'results.entry', 'results.review',
            'exports.run', 'backups.manage', 'service_accounts.manage', 'audit.view',
        ];
        $permIds = [];
        foreach ($perms as $key) {
            $permIds[$key] = Permission::firstOrCreate(['key' => $key])->id;
        }

        $roleMap = [
            'administrator' => $perms,
            'catalog_operator' => ['catalog.create', 'catalog.update', 'catalog.publish', 'catalog.search'],
            'behavioral_analyst' => ['behavior.ingest', 'behavior.analytics.view'],
            'notification_operator' => ['notifications.template.manage', 'notifications.send'],
            'reviewer' => ['results.review', 'discipline.review', 'discipline.manage'],
        ];
        foreach ($roleMap as $name => $keys) {
            $role = Role::firstOrCreate(['name' => $name]);
            $role->permissions()->sync(collect($keys)->map(fn ($k) => $permIds[$k])->all());
        }

        $admin = Role::where('name', 'administrator')->first();
        User::firstOrCreate(['username' => 'admin'], [
            'password_hash' => Hash::make('admin-meridian-12!'),
            'role_id' => $admin->id,
            'status' => 'active',
        ]);

        NotificationTemplate::firstOrCreate(['name' => 'welcome'], [
            'body_template' => 'Hello {{username}}, welcome to Meridian.',
            'variable_schema' => ['username' => 'string'],
            'active_flag' => true,
        ]);
    }
}
