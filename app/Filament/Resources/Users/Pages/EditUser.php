<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected bool $wasAdmin = false;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make(), RestoreAction::make(), ForceDeleteAction::make()];
    }

    protected function beforeSave(): void
    {
        $this->wasAdmin = $this->record->isAdmin();
    }

    protected function afterSave(): void
    {
        $user = $this->record->refresh();

        // An admin cannot lock themselves out by unticking their own admin role.
        if ($this->wasAdmin && $user->is(auth('admin')->user()) && ! $user->hasRole('admin')) {
            $user->assignRole('admin');
            Notification::make()->title(__('admin.users.cannot_edit_self_roles'))->warning()->send();
        }

        if ($user->roles()->doesntExist()) {
            $user->assignRole('customer');
        }
    }
}
