<?php

namespace App\Filament\Pages\Settings;

use App\Support\CheckoutLayout;
use BackedEnum;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;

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

    protected function mutateBeforeFill(array $values): array
    {
        return $values + ['template' => 'modern_split', 'show_payment_banner_text' => true];
    }

    protected function fields(): array
    {
        return [
            Section::make()->columns(2)->schema([
                Toggle::make('auto_complete_digital')->label(__('Mark paid orders Completed right away (digital delivery)'))->columnSpanFull(),
                Toggle::make('require_phone')->label(__('Mobile number required at checkout'))->columnSpanFull(),
                TextInput::make('pending_expiry_hours')->label(__('Cancel unpaid orders after (hours)'))->numeric()->minValue(1)->maxValue(720),
                TextInput::make('terms_page_url')->label(__('Terms page URL (adds an "I agree" checkbox)'))->url(),
            ]),
            Section::make(__('Checkout design'))
                ->description(__('How the checkout page looks. Every design keeps coupons, gift cards, order bumps, your questions, CAPTCHA and recent orders.'))
                ->columns(2)->schema([
                    Radio::make('template')->label(__('Checkout design template'))->columnSpanFull()
                        ->options(CheckoutLayout::templateOptions())->default('modern_split'),
                    Toggle::make('show_payment_banner_text')->label(__('Show a caption with the payment picture'))->default(true)->live()->columnSpanFull(),
                    TextInput::make('payment_banner_text.bn')->label(__('Payment caption (বাংলা)'))->maxLength(120)
                        ->placeholder(__('checkout.payment_banner_default', [], 'bn'))->visible(fn (Get $get) => (bool) $get('show_payment_banner_text')),
                    TextInput::make('payment_banner_text.en')->label(__('Payment caption (English)'))->maxLength(120)
                        ->placeholder(__('checkout.payment_banner_default', [], 'en'))->visible(fn (Get $get) => (bool) $get('show_payment_banner_text')),
                    FileUpload::make('payment_banner_image')->label(__('Payment picture'))->columnSpanFull()->image()
                        ->disk('uploads')->directory('checkout')->maxSize(1024)->acceptedFileTypes(['image/webp', 'image/png', 'image/jpeg'])
                        ->helperText(__('Optional. Empty uses the EPS picture (bKash, Nagad, Rocket, cards). Wide image, about 1600 × 276.')),
                ]),
            Section::make(__('Product page order form'))
                ->description(__('Arrange the order form. Phones can use a different arrangement than computers. A product can choose its own in its Linked products tab.'))
                ->columns(2)->schema([
                    Select::make('layout_desktop')->label(__('Computers and tablets'))->native(false)->live()
                        ->options(CheckoutLayout::options())->default('classic')->placeholder(CheckoutLayout::options()['classic']),
                    Select::make('layout_mobile')->label(__('Phones'))->native(false)->live()
                        ->options(['same' => __('Same as computers')] + CheckoutLayout::options())->default('same')->placeholder(__('Same as computers')),
                    Repeater::make('layout_custom')->label(__('My own order (top to bottom)'))->columnSpanFull()
                        ->visible(fn (Get $get) => in_array('custom', [$get('layout_desktop'), $get('layout_mobile')], true))
                        ->simple(Select::make('block')->options(CheckoutLayout::blockOptions())->required()->native(false))
                        ->reorderable()->reorderableWithButtons()->defaultItems(0)->addActionLabel(__('Add a part'))
                        ->helperText(__('Parts you leave out are added at the end.')),
                ]),
            Section::make(__('Linked products in the order form'))
                ->description(__('Order bumps and "bought together" products show inside the order form, so buyers tick them before paying.'))
                ->columns(2)->schema([
                    Select::make('bump_style')->label(__('Order bump look'))->native(false)->options($styles = [
                        'highlight' => __('Highlighted box (dashed border)'), 'list' => __('Plain list with picture'),
                        'cards' => __('Cards with big pictures'), 'compact' => __('One line, no picture'),
                    ])->default('highlight')->placeholder($styles['highlight']),
                    Select::make('fbt_style')->label(__('"Bought together" look'))->native(false)->options($styles)
                        ->default('cards')->placeholder($styles['cards']),
                    TextInput::make('bump_heading.bn')->label(__('Order bump title (বাংলা)'))->maxLength(120)->placeholder('বিশেষ অফার: সাথে নিন'),
                    TextInput::make('bump_heading.en')->label(__('Order bump title (English)'))->maxLength(120)->placeholder('Special offer: add this'),
                    TextInput::make('fbt_heading.bn')->label(__('"Bought together" title (বাংলা)'))->maxLength(120)->placeholder('একসাথে কিনলে ছাড়'),
                    TextInput::make('fbt_heading.en')->label(__('"Bought together" title (English)'))->maxLength(120)->placeholder('Save when you buy together'),
                    Text::make(__('Each linked product can also have its own offer line, set on the product (Linked products tab).'))->columnSpanFull(),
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
