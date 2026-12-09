<?php

namespace App\Filament\Resources\Roles\Pages;

use App\Filament\Resources\Roles\RoleResource;
use Filament\Resources\Pages\EditRecord;

class EditRole extends EditRecord
{
    use SyncsRolePermissions;

    protected static string $resource = RoleResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['permission_groups'] = static::groupedPermissions($this->record->load('permissions'));

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data = $this->pullPermissions($data);
        // Built-in role keys are fixed (code refers to them by name).
        if (array_key_exists($this->record->name, config('shebafile.roles'))) {
            unset($data['name']);
        }

        return $data;
    }

    protected function afterSave(): void
    {
        $this->pushPermissions($this->record);
    }
}
