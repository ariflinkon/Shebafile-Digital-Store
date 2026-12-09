<?php

namespace App\Filament\Resources\Products\RelationManagers;

use App\Models\CourseLesson;
use App\Models\Product;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Course lessons: video (YouTube / Vimeo / Bunny / private upload), text or a downloadable file. */
class LessonsRelationManager extends RelationManager
{
    protected static string $relationship = 'lessons';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('admin.courses.lessons');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof Product && $ownerRecord->isCourse();
    }

    public function isReadOnly(): bool
    {
        return ! auth('admin')->user()?->can('products.update');
    }

    public function form(Schema $schema): Schema
    {
        $product = $this->getOwnerRecord();

        return $schema->columns(2)->components([
            TextInput::make('title.bn')->label(__('admin.common.name').' (বাংলা)')->required()->maxLength(190),
            TextInput::make('title.en')->label(__('admin.common.name').' (English)')->maxLength(190),
            Select::make('section_id')->label(__('admin.courses.section'))->native(false)
                ->options(fn () => $product->sections()->get()->mapWithKeys(fn ($s) => [$s->id => t($s->title)])->all()),
            Radio::make('type')->label(__('admin.courses.type'))->inline()->live()->required()->default('video')
                ->options(collect(CourseLesson::TYPES)->mapWithKeys(fn ($t) => [$t => __("admin.courses.types.{$t}")])->all()),

            Grid::make(2)->columnSpanFull()->visible(fn (Get $get) => $get('type') === 'video')->schema([
                Select::make('video_provider')->label(__('admin.courses.video_provider'))->native(false)->live()->default('youtube')
                    ->options(collect(CourseLesson::PROVIDERS)->mapWithKeys(fn ($p) => [$p => __("admin.courses.providers.{$p}")])->all())
                    ->required(fn (Get $get) => $get('type') === 'video'),
                TextInput::make('video_ref')->label(__('admin.courses.video_ref'))->maxLength(2048)
                    ->helperText(__('admin.courses.video_ref_hint'))
                    ->visible(fn (Get $get) => $get('video_provider') !== 'upload')
                    ->required(fn (Get $get) => $get('type') === 'video' && $get('video_provider') !== 'upload'),
                FileUpload::make('video_upload')->label(__('admin.courses.video_upload'))
                    ->disk('local')->directory('course-videos')->visibility('private')
                    ->acceptedFileTypes(['video/mp4', 'video/webm'])->maxSize(4 * 1024 * 1024)
                    ->helperText(__('admin.courses.video_upload_hint'))
                    ->visible(fn (Get $get) => $get('video_provider') === 'upload'),
                TextInput::make('duration_minutes')->label(__('admin.courses.duration'))->numeric()->minValue(1),
            ]),

            RichEditor::make('content.bn')->label(__('admin.courses.content').' (বাংলা)')->columnSpanFull()
                ->fileAttachmentsDisk('uploads')->fileAttachmentsDirectory('courses/content'),
            RichEditor::make('content.en')->label(__('admin.courses.content').' (English)')->columnSpanFull()
                ->fileAttachmentsDisk('uploads')->fileAttachmentsDirectory('courses/content'),
            Select::make('product_file_id')->label(__('admin.courses.resource'))->native(false)
                ->helperText(__('admin.courses.resource_hint'))
                ->options(fn () => $product->files()->get()->mapWithKeys(fn ($f) => [$f->id => $f->name])->all())
                ->required(fn (Get $get) => $get('type') === 'file'),
            TextInput::make('drip_days')->label(__('admin.courses.drip_days'))->numeric()->minValue(1)
                ->helperText(__('admin.courses.drip_hint')),
            Toggle::make('is_preview')->label(__('admin.courses.is_preview')),
            Toggle::make('is_published')->label(__('admin.courses.is_published'))->default(true),
        ]);
    }

    public function table(Table $table): Table
    {
        $withUpload = function (array $data): array {
            if (($data['video_provider'] ?? null) === 'upload' && filled($data['video_upload'] ?? null)) {
                $data['video_ref'] = is_array($data['video_upload']) ? reset($data['video_upload']) : $data['video_upload'];
            }
            unset($data['video_upload']);

            return $data;
        };

        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('section'))
            ->reorderable('sort')
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('title')->label(__('admin.common.name'))->formatStateUsing(fn ($state, CourseLesson $record) => t($record->title))
                    ->description(fn (CourseLesson $record) => $record->section ? t($record->section->title) : null),
                TextColumn::make('type')->label(__('admin.courses.type'))->badge()
                    ->formatStateUsing(fn (string $state, CourseLesson $record) => __("admin.courses.types.{$state}")
                        .($record->video_provider ? ' · '.__("admin.courses.providers.{$record->video_provider}") : '')),
                TextColumn::make('duration_minutes')->label(__('admin.courses.duration'))->placeholder('—'),
                TextColumn::make('drip_days')->label(__('admin.courses.drip_days'))->placeholder('—'),
                IconColumn::make('is_preview')->label(__('admin.courses.is_preview'))->boolean(),
                IconColumn::make('is_published')->label(__('admin.courses.is_published'))->boolean(),
            ])
            ->filters([
                SelectFilter::make('section_id')->label(__('admin.courses.section'))
                    ->options(fn () => $this->getOwnerRecord()->sections()->get()->mapWithKeys(fn ($s) => [$s->id => t($s->title)])->all()),
            ])
            ->headerActions([CreateAction::make()->mutateDataUsing($withUpload)])
            ->recordActions([
                EditAction::make()
                    ->mutateRecordDataUsing(fn (array $data) => [...$data, 'video_upload' => ($data['video_provider'] ?? null) === 'upload' ? $data['video_ref'] : null])
                    ->mutateDataUsing($withUpload),
                DeleteAction::make(),
            ]);
    }
}
