<?php

namespace App\Support\Permissions;

use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Creates every permission from config('shebafile.permissions') and the
 * built-in roles. Safe to run again after a deploy:
 *  - new permissions/roles are added;
 *  - a built-in role's permissions are only (re)set when the role is new or
 *    when $resetPermissions is true, so tweaks made in the admin survive.
 */
class RoleSynchronizer
{
    public function sync(bool $resetPermissions = false): array
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $all = [];
        foreach (config('shebafile.permissions') as $group => $actions) {
            foreach ($actions as $action) {
                $all[] = Permission::findOrCreate("{$group}.{$action}", 'web')->name;
            }
        }

        $created = [];
        foreach (config('shebafile.roles') as $name => $definition) {
            $role = Role::query()->where('name', $name)->where('guard_name', 'web')->first();
            $isNew = ! $role;
            $role ??= Role::create(['name' => $name, 'guard_name' => 'web']);

            if ($isNew || $resetPermissions) {
                $role->syncPermissions($this->expand($definition['permissions'] ?? [], $all));
            }

            if ($isNew) {
                $created[] = $name;
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return ['permissions' => count($all), 'roles_created' => $created];
    }

    /** '*' = everything, 'orders.*' = every orders permission. */
    protected function expand(string|array $patterns, array $all): array
    {
        if ($patterns === '*') {
            return $all;
        }

        return collect($all)
            ->filter(fn ($perm) => collect($patterns)->contains(fn ($p) => Str::is($p, $perm)))
            ->values()->all();
    }
}
