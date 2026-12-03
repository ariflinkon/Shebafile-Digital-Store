<?php

namespace App\Filament\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * Maps a Filament resource to permissions from config('shebafile.permissions').
 *
 *   protected static string $permissionGroup = 'coupons';
 *   protected static string $viewPermission = 'view';     // canViewAny / canView
 *   protected static string $managePermission = 'manage'; // create / edit / delete
 *   // or finer: $createPermission, $updatePermission, $deletePermission
 *
 * Admins pass every check (Gate::before in AppServiceProvider).
 */
trait AuthorizesWithPermissions
{
    protected static function permission(string $action): string
    {
        return static::$permissionGroup.'.'.$action;
    }

    protected static function userCan(string $action): bool
    {
        return (bool) auth('admin')->user()?->can(static::permission($action));
    }

    public static function canViewAny(): bool
    {
        return static::userCan(static::$viewPermission ?? 'view');
    }

    public static function canView(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canCreate(): bool
    {
        return static::userCan(static::$createPermission ?? static::$managePermission ?? 'manage');
    }

    public static function canEdit(Model $record): bool
    {
        return static::userCan(static::$updatePermission ?? static::$managePermission ?? 'manage');
    }

    public static function canDelete(Model $record): bool
    {
        return static::userCan(static::$deletePermission ?? static::$managePermission ?? 'manage');
    }

    public static function canDeleteAny(): bool
    {
        return static::userCan(static::$deletePermission ?? static::$managePermission ?? 'manage');
    }
}
