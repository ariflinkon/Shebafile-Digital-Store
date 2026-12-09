<?php

namespace App\Filament\Pages\Settings;

use App\Filament\Support\PlacedInNavigation;
use App\Support\Settings;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Illuminate\Support\Arr;
use UnitEnum;

/**
 * Base for the settings screens. Each screen edits one JSON group of the
 * `settings` table. Encrypted keys (API secrets, passwords) are never sent
 * back to the browser: the field shows empty, and an empty value keeps the
 * stored secret.
 */
abstract class SettingsPage extends Page
{
    use PlacedInNavigation;

    protected static string|UnitEnum|null $navigationGroup = 'settings';

    public ?array $data = [];

    abstract public static function group(): string;

    abstract protected function fields(): array;

    public static function canAccess(): bool
    {
        return (bool) auth('admin')->user()?->can('settings.manage');
    }

    public function mount(): void
    {
        $settings = app(Settings::class);
        $values = $settings->group(static::group());

        foreach (array_keys($values) as $field) {
            if ($settings->isEncrypted(static::group().'.'.$field)) {
                $values[$field] = null;
            }
        }

        $this->form->fill($this->mutateBeforeFill($values));
    }

    protected function mutateBeforeFill(array $values): array
    {
        return $values;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components($this->fields())->statePath('data');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([Actions::make($this->formActions())->key('form-actions')]),
        ]);
    }

    protected function formActions(): array
    {
        return [Action::make('save')->label(__('admin.common.save'))->submit('save')->keyBindings(['mod+s'])];
    }

    protected function mutateBeforeSave(array $data): array
    {
        return $data;
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $data = $this->mutateBeforeSave($this->form->getState());
        app(Settings::class)->setGroup(static::group(), $data);

        activity('settings')->causedBy(auth('admin')->user())
            ->withProperties(['group' => static::group(), 'keys' => array_keys(Arr::except($data, []))])
            ->log('settings_updated');

        Notification::make()->title(__('admin.common.saved'))->success()->send();
        $this->mount();
    }

    /** True when an encrypted setting already holds a value (used for helper texts). */
    protected static function hasSecret(string $key): bool
    {
        return filled(setting(static::group().'.'.$key));
    }

    protected static function secretHint(string $key): string
    {
        return __('admin.common.secret_hint').(static::hasSecret($key) ? ' '.__('admin.common.secret_set') : '');
    }
}
