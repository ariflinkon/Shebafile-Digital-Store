<?php

namespace App\Filament\Resources\Roles\Pages;

use Illuminate\Support\Arr;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Turns the grouped checkboxes into a flat permission list and back. */
trait SyncsRolePermissions
{
    protected array $selectedPermissions = [];

    protected function pullPermissions(array $data): array
    {
        $this->selectedPermissions = array_values(array_unique(Arr::flatten($data['permission_groups'] ?? [])));
        unset($data['permission_groups']);
        $data['guard_name'] = 'web';

        return $data;
    }

    protected function pushPermissions(Role $role): void
    {
        if ($role->name !== 'admin') {
            $role->syncPermissions($this->selectedPermissions);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    protected static function groupedPermissions(Role $role): array
    {
        $groups = [];
        foreach ($role->permissions->pluck('name') as $name) {
            $groups[strstr($name, '.', true)][] = $name;
        }

        return $groups;
    }
}
