<?php

namespace App\Traits;

trait HasPermissions
{
    public function hasPermissionTo($permission)
    {
        // A user without a role has no permissions
        return $this->rule?->permissions()->where('name', $permission)->exists() ?? false;
    }

    public function isSuperAdmin(): bool
    {
        return $this->rule_id !== null
            && (int) $this->rule_id === (int) config('route_permissions.super_admin_rule_id');
    }
}
