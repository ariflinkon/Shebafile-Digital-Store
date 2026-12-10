<?php

namespace App\Filament\Pages\Settings;

use BackedEnum;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;

class CheckoutSettings extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shopping-cart';

    protected static ?string $slug = 'settings/checkout';

    protected static ?int $navigationSort = 8;

    public static function group(): string
    {
        return 'checkout';
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.settings.checkout');
    }

    public function getTitle(): string
    {
        return __('admin.settings.checkout');
    }

    protected function fields(): array
    {
        return [
            Section::make()->columns(2)->schema([
                Toggle::make('auto_complete_digital')->label(__('Mark paid orders Completed right away (digital delivery)'))->columnSpanFull(),
                Toggle::make('require_phone')->label(__('Mobile number required at checkout'))->columnSpanFull(),
                TextInput::make('pending_expiry_hours')->label(__('Cancel unpaid orders after (hours)'))->numeric()->minValue(1)->maxValue(720),
                TextInput::make('terms_page_url')->label(__('Terms page URL (adds an "I agree" checkbox)'))->url(),
                Select::make('bump_position')->label(__('Product page order form: where linked (order bump) products show'))->native(false)
                    ->options([
                        'after_fields' => __('Under the customer fields'),
                        'top' => __('At the top of the form'),
                        'above_button' => __('Just above the order button'),
                        'below_button' => __('Under the order button'),
                    ])->default('after_fields')->placeholder(__('Under the customer fields')),
                Select::make('note_position')->label(__('Product page order form: where the comment box shows'))->native(false)
                    ->options(['above_button' => __('Just above the order button'), 'after_fields' => __('With the customer fields'), 'hidden' => __('Do not show on the product page')])
                    ->default('above_button')->placeholder(__('Just above the order button')),
            ]),
            Section::make(__('Checkout form fields'))
                ->description(__('Name and e-mail are always asked: files are sent to the e-mail. Fewer fields usually means more sales.'))
                ->columns(3)->schema([
                    Select::make('field_phone')->label(__('Mobile number'))->native(false)->options($modes = [
                        'required' => __('Required'), 'optional' => __('Optional'), 'hidden' => __('Hidden'),
                    ])->placeholder(__('Use the switch above')),
                    Select::make('field_district')->label(__('District'))->native(false)->options($modes)->default('optional'),
                    Select::make('field_note')->label(__('Order note'))->native(false)->options($modes)->default('optional'),
                    Repeater::make('custom_fields')->label(__('Your own questions'))->columnSpanFull()->columns(4)->defaultItems(0)
                        ->addActionLabel(__('Add a question'))
                        ->itemLabel(fn (array $state) => $state['label']['en'] ?? $state['label']['bn'] ?? null)
                        ->schema([
                            TextInput::make('key')->label(__('Field id'))->required()->alphaDash()->maxLength(40)
                                ->helperText(__('Short, English, no spaces, e.g. company')),
                            TextInput::make('label.bn')->label(__('Question (বাংলা)'))->required()->maxLength(120),
                            TextInput::make('label.en')->label(__('Question (English)'))->maxLength(120),
                            Select::make('type')->label(__('Type'))->native(false)->default('text')->live()->options([
                                'text' => __('Short text'), 'textarea' => __('Long text'), 'select' => __('Choose one'), 'checkbox' => __('Tick box'),
                            ]),
                            TextInput::make('options')->label(__('Choices (comma separated)'))->columnSpan(3)
                                ->visible(fn ($get) => $get('type') === 'select')->requiredIf('type', 'select'),
                            Toggle::make('required')->label(__('Required')),
                        ]),
                ]),
        ];
    }
}
