<?php

namespace App\Filament\Pages\Settings;

use BackedEnum;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;

/** Invoice / receipt PDF: seller details, VAT (BIN), footer text and the e-mail attachment. */
class InvoiceSettings extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $slug = 'settings/invoices';

    protected static ?int $navigationSort = 9;

    public static function group(): string
    {
        return 'invoice';
    }

    public static function getNavigationLabel(): string
    {
        return __('Invoices & VAT');
    }

    public function getTitle(): string
    {
        return __('Invoices & VAT');
    }

    protected function fields(): array
    {
        return [
            Section::make(__('Seller'))->columns(2)->schema([
                TextInput::make('company_name')->label(__('Company name'))->placeholder(t(setting('general.site_name')))
                    ->helperText(__('Empty = site name.')),
                TextInput::make('prefix')->label(__('Invoice number prefix'))->maxLength(12)->placeholder('INV-')
                    ->helperText(__('Invoice number = prefix + order number.')),
                Textarea::make('address')->label(__('Address'))->rows(3)->helperText(__('Empty = the address in General settings.')),
                FileUpload::make('logo')->label(__('Logo on the invoice'))->image()->disk('uploads')->directory('brand')
                    ->helperText(__('PNG or JPG. Empty = site logo.')),
            ]),
            Section::make(__('VAT'))->columns(2)->schema([
                TextInput::make('bin')->label(__('BIN (VAT registration number)'))->maxLength(30)->helperText(__('Printed on every invoice when set.')),
                TextInput::make('vat_rate')->label(__('VAT included in prices (%)'))->numeric()->minValue(0)->maxValue(50)->suffix('%')
                    ->helperText(__('0 = no VAT line. Prices stay the same; the invoice shows the VAT part.')),
            ]),
            Section::make(__('Footer and e-mail'))->columns(2)->schema([
                Textarea::make('footer.bn')->label(__('Footer (বাংলা)'))->rows(2),
                Textarea::make('footer.en')->label(__('Footer (English)'))->rows(2),
                Toggle::make('attach_to_email')->label(__('Attach the invoice PDF to the order e-mail'))->columnSpanFull(),
            ]),
        ];
    }

    protected function mutateBeforeSave(array $data): array
    {
        $data['vat_rate'] = round((float) ($data['vat_rate'] ?? 0), 2);

        return $data;
    }
}
