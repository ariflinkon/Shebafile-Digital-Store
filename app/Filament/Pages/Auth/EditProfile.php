<?php

namespace App\Filament\Pages\Auth;

use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Forms\Components\Select;
use Filament\Schemas\Schema;

/** Staff profile: name, e-mail, password, admin language, plus the 2FA section Filament adds. */
class EditProfile extends BaseEditProfile
{
    public function form(Schema $schema): Schema
    {
        return $schema->components([
            $this->getNameFormComponent(),
            $this->getEmailFormComponent(),
            Select::make('admin_locale')
                ->label(__('admin.profile.language'))
                ->options(collect(config('shebafile.locales'))->map(fn ($l) => $l['native'])->all())
                ->placeholder(__('admin.profile.language_default'))
                ->native(false),
            $this->getPasswordFormComponent(),
            $this->getPasswordConfirmationFormComponent(),
            $this->getCurrentPasswordFormComponent(),
        ]);
    }
}
