<?php

namespace App\Filament\Support;

use App\Support\Slug;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;

/** Form pieces shared by pages, blog posts and help articles. */
class ContentFields
{
    public static function title(string $name = 'title', ?string $label = null): Grid
    {
        $label ??= __('Title');

        return Grid::make(2)->schema([
            TextInput::make("$name.bn")->label($label.' (বাংলা)')->requiredWithout("$name.en")->maxLength(200),
            TextInput::make("$name.en")->label($label.' (English)')->maxLength(200),
        ]);
    }

    public static function slug(?\Closure $rule = null): TextInput
    {
        $input = TextInput::make('slug')->label(__('admin.common.slug'))->maxLength(150)
            ->helperText(__('admin.common.slug_hint'))
            ->dehydrateStateUsing(fn ($state) => filled($state) ? Slug::make($state) : null)
            ->unique(ignoreRecord: true);

        return $rule ? $input->rule($rule) : $input;
    }

    public static function richText(string $name, string $label, string $directory): array
    {
        return [
            RichEditor::make("$name.bn")->label($label.' (বাংলা)')->fileAttachmentsDisk('uploads')->fileAttachmentsDirectory($directory),
            RichEditor::make("$name.en")->label($label.' (English)')->fileAttachmentsDisk('uploads')->fileAttachmentsDirectory($directory),
        ];
    }

    public static function seo(): Section
    {
        return Section::make('SEO')->collapsed()->schema([
            TextInput::make('seo.title')->label(__('admin.seo.title'))->maxLength(70),
            Textarea::make('seo.description')->label(__('admin.seo.description'))->rows(2)->maxLength(170),
            Toggle::make('seo.noindex')->label(__('admin.seo.noindex')),
        ]);
    }

    public static function statusOptions(array $statuses): array
    {
        return collect($statuses)->mapWithKeys(fn ($s) => [$s => __('admin.content.statuses.'.$s)])->all();
    }

    public static function statusColor(string $status): string
    {
        return match ($status) {
            'published' => 'success', 'scheduled' => 'info', default => 'gray',
        };
    }
}
