<?php

namespace App\Services;

use App\Models\DataScope;

class DataScopeResolver
{
    public function resolveFor(object $principal): array
    {
        $type = method_exists($principal, 'isServiceAccount') && $principal->isServiceAccount() ? 'service_account' : 'user';
        $direct = DataScope::where('principal_type', $type)
            ->where('principal_id', $principal->getKey())
            ->get();

        $roleScopes = collect();
        if ($principal->role_id ?? null) {
            $roleScopes = DataScope::where('principal_type', 'role')
                ->where('principal_id', $principal->role_id)
                ->get();
        }
        return [
            'campus_org' => $direct->pluck('campus_or_org_scope')->merge($roleScopes->pluck('campus_or_org_scope'))->filter()->unique()->values()->all(),
            'subject' => $direct->pluck('subject_scope')->merge($roleScopes->pluck('subject_scope'))->filter()->unique()->values()->all(),
            'time_range' => $direct->pluck('time_range_scope')->merge($roleScopes->pluck('time_range_scope'))->filter()->unique()->values()->all(),
        ];
    }
}
