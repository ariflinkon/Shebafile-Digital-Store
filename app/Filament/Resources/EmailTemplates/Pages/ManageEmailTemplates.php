<?php

namespace App\Filament\Resources\EmailTemplates\Pages;

use App\Filament\Resources\EmailTemplates\EmailTemplateResource;
use App\Models\EmailTemplate;
use App\Services\Mail\EmailTemplates;
use App\Services\Mail\EmailTemplateTransfer;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Throwable;

class ManageEmailTemplates extends ManageRecords
{
    protected static string $resource = EmailTemplateResource::class;

    protected function getHeaderActions(): array
    {
        $transfer = fn () => app(EmailTemplateTransfer::class);
        $date = fn () => now()->format('Y-m-d');

        return [
            ActionGroup::make([
                Action::make('exportJson')->label(__('Export all (JSON)'))->icon('heroicon-o-arrow-down-tray')
                    ->action(fn () => response()->streamDownload(fn () => print ($transfer()->export()), 'shebafile-email-templates-'.$date().'.json', ['Content-Type' => 'application/json'])),
                Action::make('sampleJson')->label(__('Download sample JSON'))->icon('heroicon-o-document-arrow-down')
                    ->action(fn () => response()->streamDownload(fn () => print ($transfer()->sample()), 'shebafile-email-templates-sample.json', ['Content-Type' => 'application/json'])),
            ])->label(__('Export'))->icon('heroicon-o-arrow-down-tray')->button()->color('gray'),

            Action::make('import')->label(__('Import'))->icon('heroicon-o-arrow-up-tray')->color('gray')
                ->visible(fn () => EmailTemplateResource::canCreate())
                ->modalWidth('3xl')
                ->modalDescription(__('Pre-inlined JSON is the fastest: one or many templates (key, subject, preheader, HTML per language) are read with plain JSON decoding and saved in milliseconds. Download the sample JSON to see the shape. A single .html file works too.'))
                ->schema([
                    Radio::make('format')->label(__('Format'))->inline()->default('json')->live()->required()
                        ->options(['json' => __('Pre-inlined JSON (recommended, fastest)'), 'html' => __('HTML file or pasted HTML')]),
                    FileUpload::make('file')->label(fn (Get $get) => $get('format') === 'html' ? __('.html file') : __('.json file'))
                        ->storeFiles(false)->maxSize(2048)
                        ->acceptedFileTypes(['application/json', 'text/plain', 'text/html', 'application/octet-stream']),
                    Textarea::make('paste')->label(__('…or paste it here'))->rows(8)
                        ->extraInputAttributes(['style' => 'font-family:Consolas,Menlo,monospace;font-size:12px']),
                    Grid::make(2)->visible(fn (Get $get) => $get('format') === 'html')->schema([
                        Select::make('key')->label(__('E-mail'))->options(EmailTemplateResource::options())->native(false)
                            ->required(fn (Get $get) => $get('format') === 'html'),
                        Select::make('locale')->label(__('Language'))->native(false)->default('both')->selectablePlaceholder(false)
                            ->options(['both' => __('Both'), 'bn' => 'বাংলা', 'en' => 'English']),
                        TextInput::make('subject_bn')->label(__('Subject (বাংলা)'))->maxLength(190),
                        TextInput::make('subject_en')->label(__('Subject (English)'))->maxLength(190),
                        TextInput::make('preheader_bn')->label(__('Preheader (বাংলা)'))->maxLength(190),
                        TextInput::make('preheader_en')->label(__('Preheader (English)'))->maxLength(190),
                    ]),
                ])
                ->action(function (array $data) use ($transfer) {
                    $file = $data['file'] ?? null;
                    $content = $file instanceof TemporaryUploadedFile ? (string) file_get_contents($file->getRealPath()) : trim((string) ($data['paste'] ?? ''));
                    if ($content === '') {
                        Notification::make()->warning()->title(__('Choose a file or paste the content.'))->send();

                        return;
                    }
                    try {
                        if (($data['format'] ?? 'json') === 'html') {
                            $transfer()->importHtml((string) $data['key'], $content, (string) ($data['locale'] ?? 'both'),
                                array_filter(['bn' => $data['subject_bn'] ?? null, 'en' => $data['subject_en'] ?? null]),
                                array_filter(['bn' => $data['preheader_bn'] ?? null, 'en' => $data['preheader_en'] ?? null]));
                            $body = __('The HTML was compiled and saved.');
                            $warn = false;
                        } else {
                            $started = microtime(true);
                            $result = $transfer()->importJson($content);
                            $body = __(':created new, :updated updated in :ms ms.', [
                                'created' => $result['created'], 'updated' => $result['updated'], 'ms' => max(1, (int) round((microtime(true) - $started) * 1000)),
                            ]).($result['skipped'] ? ' '.__('Skipped (unknown key): :keys', ['keys' => implode(', ', $result['skipped'])]) : '');
                            $warn = (bool) $result['skipped'];
                        }
                    } catch (Throwable $e) {
                        Notification::make()->danger()->title(__('Import failed'))->body($e->getMessage())->send();

                        return;
                    }
                    activity('import')->causedBy(auth('admin')->user())->log('e-mail templates imported');
                    Notification::make()->{$warn ? 'warning' : 'success'}()->title(__('Templates imported'))->body($body)->send();
                }),

            Action::make('addAll')->label(__('Add all e-mails'))->icon('heroicon-o-queue-list')->color('gray')
                ->visible(fn () => EmailTemplateResource::canCreate())
                ->requiresConfirmation()
                ->modalDescription(__('Every store e-mail gets a row here, ready to edit (layout, version, wording or custom HTML). Until you change them they send exactly as now.'))
                ->action(function () {
                    $existing = EmailTemplate::query()->pluck('key')->all();
                    $added = 0;
                    foreach (array_diff(array_keys(EmailTemplates::KEYS), $existing) as $key) {
                        EmailTemplate::create(['key' => $key, 'is_active' => true, 'html_mode' => false]);
                        $added++;
                    }
                    Notification::make()->success()->title(__(':count e-mails added.', ['count' => $added]))->send();
                }),

            CreateAction::make()->label(__('Change an e-mail'))->modalWidth('7xl'),
        ];
    }
}
