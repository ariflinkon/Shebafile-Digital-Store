<?php

namespace App\Filament\Support;

use App\Models\Category;
use App\Models\Product;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;

/**
 * The block builder used for pages and product landing sections.
 * Text fields come in Bangla + English pairs; the storefront shows the visitor's language
 * (see App\Support\Blocks\BlockResolver).
 */
class BlockBuilder
{
    /** The home page's built-in sections (they fill themselves from the catalog; texts are optional overrides). */
    public const HOME_SECTIONS = ['home_hero' => 'heroicon-o-sparkles', 'home_why' => 'heroicon-o-shield-check', 'home_spotlight' => 'heroicon-o-trophy',
        'home_tabs' => 'heroicon-o-squares-2x2', 'home_tools' => 'heroicon-o-calculator', 'home_people' => 'heroicon-o-user-group', 'home_stats' => 'heroicon-o-chart-bar'];

    public static function make(string $name = 'blocks', bool $forProduct = false, bool $forHome = false): Builder
    {
        $home = [];
        if ($forHome) {
            foreach (self::HOME_SECTIONS as $type => $icon) {
                $home[] = static::block($type, $icon, [
                    ...static::pair('heading', __('Heading (empty = default)'), max: 160),
                    ...static::pair('text', __('Text under the heading (empty = default)'), textarea: true),
                ]);
            }
        }
        $blocks = [...$home,
            static::block('hero', 'heroicon-o-sparkles', [
                ...static::pair('eyebrow', __('Small text above the heading'), max: 80),
                ...static::pair('heading', __('Heading'), required: true, max: 160),
                ...static::pair('text', __('Text'), textarea: true),
                static::image('image', __('Image')),
                Radio::make('style')->label(__('Style'))->options(['light' => __('Light'), 'brand' => __('Brand colour'), 'dark' => __('Dark')])->default('light')->inline(),
                ...static::button('button'),
                ...static::button('secondary', __('Second button')),
            ]),
            static::block('rich_text', 'heroicon-o-document-text', [
                RichEditor::make('content.bn')->label(__('Text').' (বাংলা)')->fileAttachmentsDisk('uploads')->fileAttachmentsDirectory('pages'),
                RichEditor::make('content.en')->label(__('Text').' (English)')->fileAttachmentsDisk('uploads')->fileAttachmentsDirectory('pages'),
            ]),
            static::block('features', 'heroicon-o-squares-2x2', [
                ...static::pair('heading', __('Heading')),
                Radio::make('columns')->label(__('Columns'))->options([2 => '2', 3 => '3', 4 => '4'])->default(3)->inline(),
                Repeater::make('items')->label(__('Items'))->collapsible()->cloneable()->minItems(1)->schema([
                    Select::make('icon')->label(__('Icon'))->options(static::icons())->searchable(),
                    ...static::pair('title', __('Title'), required: true, max: 120),
                    ...static::pair('text', __('Text'), textarea: true),
                ])->itemLabel(fn (array $state) => $state['title']['bn'] ?? $state['title']['en'] ?? null),
            ]),
            static::block('image', 'heroicon-o-photo', [
                static::image('image', __('Image'))->required(),
                ...static::pair('caption', __('Caption')),
                TextInput::make('link')->label(__('Link (optional)'))->maxLength(500),
            ]),
            static::block('video', 'heroicon-o-play-circle', [
                TextInput::make('url')->label(__('YouTube, Vimeo or Facebook video link'))->required()->url(),
                ...static::pair('caption', __('Caption')),
            ]),
            static::block('gallery', 'heroicon-o-rectangle-stack', [
                FileUpload::make('images')->label(__('Images'))->image()->multiple()->reorderable()->disk('uploads')->directory('pages')->maxSize(4096)->maxFiles(20)->required(),
                ...static::pair('caption', __('Caption')),
            ]),
            static::block('faq', 'heroicon-o-question-mark-circle', [
                ...static::pair('heading', __('Heading')),
                Repeater::make('items')->label(__('Questions'))->collapsible()->minItems(1)->schema([
                    ...static::pair('question', __('Question'), required: true),
                    ...static::pair('answer', __('Answer'), textarea: true),
                ])->itemLabel(fn (array $state) => $state['question']['bn'] ?? $state['question']['en'] ?? null),
            ]),
            static::block('testimonials', 'heroicon-o-chat-bubble-bottom-center-text', [
                ...static::pair('heading', __('Heading')),
                Repeater::make('items')->label(__('Testimonials'))->collapsible()->minItems(1)->schema([
                    TextInput::make('name')->label(__('Name'))->required()->maxLength(80),
                    ...static::pair('role', __('Role or company'), max: 80),
                    ...static::pair('text', __('What they said'), textarea: true),
                    static::image('photo', __('Photo')),
                    Select::make('rating')->label(__('Stars'))->options([5 => '★★★★★', 4 => '★★★★', 3 => '★★★'])->default(5),
                ])->itemLabel(fn (array $state) => $state['name'] ?? null),
            ]),
            static::block('cta', 'heroicon-o-cursor-arrow-rays', [
                ...static::pair('heading', __('Heading'), required: true),
                ...static::pair('text', __('Text'), textarea: true),
                Radio::make('style')->label(__('Style'))->options(['brand' => __('Brand colour'), 'light' => __('Light'), 'dark' => __('Dark')])->default('brand')->inline(),
                ...static::button('button'),
            ]),
            static::block('products', 'heroicon-o-shopping-bag', [
                ...static::pair('heading', __('Heading')),
                Select::make('source')->label(__('Which products'))->native(false)->live()->default('manual')->options([
                    'manual' => __('Chosen by hand'), 'category' => __('From a category'), 'featured' => __('Featured'),
                    'bestsellers' => __('Best sellers'), 'latest' => __('Newest'),
                ]),
                Select::make('product_ids')->label(__('Products'))->multiple()->searchable()
                    ->visible(fn (Get $get) => $get('source') === 'manual')
                    ->getSearchResultsUsing(fn (string $search) => static::searchProducts($search))
                    ->getOptionLabelsUsing(fn (array $values) => static::productLabels($values)),
                Select::make('category_id')->label(__('Category'))->searchable()->visible(fn (Get $get) => $get('source') === 'category')
                    ->options(fn () => Category::query()->orderBy('sort')->get()->mapWithKeys(fn ($c) => [$c->id => t($c->name)])->all()),
                TextInput::make('limit')->label(__('How many'))->numeric()->minValue(1)->maxValue(24)->default(8)
                    ->visible(fn (Get $get) => $get('source') !== 'manual'),
            ]),
            static::block('buy_box', 'heroicon-o-credit-card', [
                ...static::pair('heading', __('Heading')),
                ...static::pair('text', __('Text'), textarea: true),
                Select::make('product_id')->label(__('Product'))->searchable()
                    ->helperText($forProduct ? __('Empty = this product.') : null)->required(! $forProduct)
                    ->getSearchResultsUsing(fn (string $search) => static::searchProducts($search))
                    ->getOptionLabelUsing(fn ($value) => static::productLabels([$value])[$value] ?? null),
            ]),
            static::block('stats', 'heroicon-o-chart-bar', [
                Repeater::make('items')->label(__('Numbers'))->grid(2)->minItems(1)->maxItems(6)->schema([
                    TextInput::make('value')->label(__('Number'))->required()->maxLength(20)->placeholder('10,000+'),
                    ...static::pair('label', __('Label'), required: true, max: 80),
                ]),
            ]),
            static::block('steps', 'heroicon-o-list-bullet', [
                ...static::pair('heading', __('Heading')),
                Repeater::make('items')->label(__('Steps'))->collapsible()->minItems(1)->schema([
                    ...static::pair('title', __('Title'), required: true, max: 120),
                    ...static::pair('text', __('Text'), textarea: true),
                ]),
            ]),
            static::block('countdown', 'heroicon-o-clock', [
                ...static::pair('heading', __('Heading'), required: true),
                ...static::pair('text', __('Text')),
                Radio::make('mode')->label(__('Timer'))->live()->default('fixed')->inline()->options([
                    'fixed' => __('Fixed end date (same for everyone)'),
                    'evergreen' => __('Evergreen (starts on each visitor\'s first visit)'),
                ]),
                DateTimePicker::make('ends_at')->label(__('Ends at'))->native(false)->seconds(false)
                    ->visible(fn (Get $get) => ($get('mode') ?? 'fixed') === 'fixed')
                    ->required(fn (Get $get) => ($get('mode') ?? 'fixed') === 'fixed')
                    ->helperText(__('Hidden automatically once it has ended.')),
                TextInput::make('hours')->label(__('Hours for each visitor'))->numeric()->integer()->minValue(1)->maxValue(720)->default(24)
                    ->visible(fn (Get $get) => $get('mode') === 'evergreen')
                    ->required(fn (Get $get) => $get('mode') === 'evergreen')
                    ->helperText(__('Counts down from the visitor\'s first visit; hidden for them after it ends.')),
            ]),
            static::block('custom_html', 'heroicon-o-code-bracket', [
                Textarea::make('html')->label(__('HTML'))->rows(10)->maxLength(65000)->columnSpanFull()->extraInputAttributes(['style' => 'font-family:monospace']),
                Textarea::make('css')->label(__('CSS (optional)'))->rows(5)->maxLength(30000)->columnSpanFull()->extraInputAttributes(['style' => 'font-family:monospace']),
                Textarea::make('js')->label(__('JavaScript (optional)'))->rows(5)->maxLength(30000)->columnSpanFull()->extraInputAttributes(['style' => 'font-family:monospace'])
                    ->helperText(__('Runs on the page as written. Only paste code you trust.')),
            ]),
        ];

        return Builder::make($name)->hiddenLabel()->blocks($blocks)->collapsible()->cloneable()->reorderableWithButtons()
            ->blockNumbers(false)->blockPickerColumns(3)->addActionLabel(__('Add a section'));
    }

    protected static function block(string $type, string $icon, array $schema): Block
    {
        return Block::make($type)->label(__('admin.content.blocks.'.$type))->icon($icon)->schema([
            ...$schema,
            Grid::make(2)->schema([
                TextInput::make('anchor')->label(__('Section ID (for #links)'))->maxLength(40)->alphaDash(),
                Toggle::make('hidden')->label(__('Hide this section'))->inline(false),
            ]),
        ])->columns(2);
    }

    /** Bangla + English inputs stored as {"bn": "...", "en": "..."}. */
    protected static function pair(string $name, string $label, bool $required = false, bool $textarea = false, int $max = 255): array
    {
        $make = fn (string $locale, string $suffix) => ($textarea
            ? Textarea::make("$name.$locale")->rows(3)->maxLength(2000)
            : TextInput::make("$name.$locale")->maxLength($max))->label($label.' '.$suffix);

        return [
            $make('bn', '(বাংলা)')->when($required, fn ($c) => $c->requiredWithout("$name.en")),
            $make('en', '(English)'),
        ];
    }

    protected static function button(string $name, ?string $label = null): array
    {
        return [
            ...static::pair($name.'_label', $label ?? __('Button text'), max: 60),
            TextInput::make($name.'_url')->label(($label ?? __('Button')).' '.__('link'))->maxLength(500),
        ];
    }

    protected static function image(string $name, string $label): FileUpload
    {
        return FileUpload::make($name)->label($label)->image()->disk('uploads')->directory('pages')->maxSize(4096);
    }

    protected static function searchProducts(string $search): array
    {
        return Product::query()->where(fn ($q) => $q->where('slug', 'like', "%$search%")->orWhere('name', 'like', "%$search%"))
            ->limit(30)->get(['id', 'name'])->mapWithKeys(fn ($p) => [$p->id => t($p->name)])->all();
    }

    protected static function productLabels(array $ids): array
    {
        return Product::query()->whereIn('id', $ids)->get(['id', 'name'])->mapWithKeys(fn ($p) => [$p->id => t($p->name)])->all();
    }

    /** A short list of icons that read well on a store (Heroicons, already in Filament). */
    public static function icons(): array
    {
        return collect(['bolt', 'shield-check', 'arrow-down-tray', 'clock', 'star', 'heart', 'sparkles', 'check-badge', 'globe-alt',
            'device-phone-mobile', 'computer-desktop', 'document-text', 'academic-cap', 'chat-bubble-left-right', 'lifebuoy',
            'credit-card', 'gift', 'rocket-launch', 'light-bulb', 'cog-6-tooth', 'lock-closed', 'currency-bangladeshi', 'users', 'play-circle'])
            ->mapWithKeys(fn ($i) => ['heroicon-o-'.$i => str_replace('-', ' ', $i)])->all();
    }
}
