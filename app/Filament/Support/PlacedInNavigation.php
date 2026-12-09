<?php

namespace App\Filament\Support;

use UnitEnum;

/** Reads the sidebar group, order and parent of a screen from AdminNavigation. */
trait PlacedInNavigation
{
    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return AdminNavigation::for(static::class)[0] ?? parent::getNavigationGroup();
    }

    public static function getNavigationSort(): ?int
    {
        return AdminNavigation::for(static::class)[1] ?? parent::getNavigationSort();
    }

    public static function getNavigationParentItem(): ?string
    {
        $parent = AdminNavigation::for(static::class)[2] ?? null;

        return $parent ? $parent::getNavigationLabel() : parent::getNavigationParentItem();
    }
}
