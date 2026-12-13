<?php

namespace App\Services\Tools;

use App\Models\Tool;
use App\Models\ToolPlan;
use App\Support\Slug;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use RuntimeException;
use ZipArchive;

/**
 * Tool bundles: a .zip with tool.json (settings), index.html (the tool), premium.html (paid details, only sent to
 * buyers), script.js, style.css and images/fonts. Images go to public/uploads/tools/{slug}/; write {{assets}} in
 * the HTML/CSS/JS for that folder's URL. No PHP or Blade is accepted, so a bundle can never run code on the server.
 */
class ToolBundle
{
    public const CODE_FILES = ['index.html' => 'markup', 'premium.html' => 'premium', 'script.js' => 'script', 'style.css' => 'style'];

    public const ASSET_EXTENSIONS = ['png', 'jpg', 'jpeg', 'webp', 'gif', 'avif', 'woff', 'woff2', 'json', 'csv', 'txt'];

    public const MAX_FILES = 100;

    public const MAX_BYTES = 20 * 1024 * 1024;

    public static function assetsDir(string $slug): string
    {
        return public_path('uploads/tools/'.$slug);
    }

    public static function assetsUrl(string $slug): string
    {
        return '/uploads/tools/'.$slug;
    }

    /** Import (or update, same slug) a tool from a bundle zip. */
    public function import(string $zipPath): Tool
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException(__('The file is not a valid .zip bundle.'));
        }

        try {
            [$files, $prefix] = $this->entries($zip);
            if (! isset($files['tool.json'])) {
                throw new RuntimeException(__('The bundle has no tool.json.'));
            }
            $manifest = json_decode((string) $zip->getFromIndex($files['tool.json']), true);
            if (! is_array($manifest)) {
                throw new RuntimeException(__('tool.json is not valid JSON.'));
            }
            $data = $this->validate($manifest);

            $code = [];
            foreach (self::CODE_FILES as $file => $key) {
                if (isset($files[$file])) {
                    $code[$key] = str_replace('{{assets}}', self::assetsUrl($data['slug']), (string) $zip->getFromIndex($files[$file]));
                }
            }
            if (blank($code['markup'] ?? null)) {
                throw new RuntimeException(__('The bundle has no index.html.'));
            }

            $assets = array_filter($files, fn ($index, $name) => ! isset(self::CODE_FILES[$name]) && $name !== 'tool.json'
                && in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::ASSET_EXTENSIONS, true), ARRAY_FILTER_USE_BOTH);

            // Images are unpacked to a staging folder first and only swapped in after the database saved the tool,
            // so a failed import never leaves the live tool without its images.
            $staging = self::assetsDir($data['slug']).'.importing-'.bin2hex(random_bytes(4));
            try {
                foreach ($assets as $name => $index) {
                    $target = $staging.'/'.$name;
                    File::ensureDirectoryExists(dirname($target));
                    File::put($target, (string) $zip->getFromIndex($index));
                }
                $tool = DB::transaction(fn () => $this->saveTool($data, $code));
            } catch (\Throwable $e) {
                File::deleteDirectory($staging);

                throw $e;
            }

            $dir = self::assetsDir($tool->slug);
            File::deleteDirectory($dir);
            if (is_dir($staging)) {
                File::moveDirectory($staging, $dir);
            }

            return $tool;
        } finally {
            $zip->close();
        }
    }

    /** Create or update the tool row and its plans (inside the import transaction). */
    protected function saveTool(array $data, array $code): Tool
    {
        $tool = Tool::query()->firstOrNew(['slug' => $data['slug']]);
        if ($tool->exists && $tool->source !== 'bundle') {
            throw new RuntimeException(__('A built-in tool already uses this slug.'));
        }
        $tool->fill([
            'name' => $data['name'], 'summary' => $data['summary'] ?? null, 'description' => $data['description'] ?? null,
            'icon' => $data['icon'] ?? 'calc', 'source' => 'bundle', 'type' => $data['type'] ?? 'free',
            'requires_login' => $data['requires_login'] ?? true, 'unlock_price' => $data['unlock_price'] ?? null,
            'unlock_hours' => $data['unlock_hours'] ?? 24, 'code' => $code, 'config' => $data['settings'] ?? null,
            'export_fee_enabled' => $data['export_fee_enabled'] ?? false, 'export_price' => $data['export_price'] ?? null,
            'export_formats' => $data['export_formats'] ?? null, 'export_hours' => $data['export_hours'] ?? 24,
        ]);
        if (! $tool->exists) {
            $tool->sort_order = (int) Tool::query()->max('sort_order') + 1;
            $tool->is_active = false; // the admin switches it on after a look
        }
        $tool->save();

        foreach ((array) ($data['plans'] ?? []) as $months => $price) {
            ToolPlan::query()->updateOrCreate(['tool_id' => $tool->id, 'months' => (int) $months], ['price' => $price, 'is_active' => true]);
        }

        return $tool;
    }

    /** A bundle zip of a tool (to back it up, edit it locally or move it to another store). */
    public function export(Tool $tool): string
    {
        // tempnam() creates the (empty) file itself: give that file the .zip name instead of leaving it behind.
        $temp = tempnam(sys_get_temp_dir(), 'tool');
        $path = $temp.'.zip';
        rename($temp, $path);
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('tool.json', json_encode(array_filter([
            'slug' => $tool->slug, 'name' => $tool->name, 'summary' => $tool->summary, 'description' => $tool->description,
            'icon' => $tool->icon, 'type' => $tool->type, 'requires_login' => $tool->requires_login,
            'unlock_price' => $tool->unlock_price !== null ? (float) $tool->unlock_price : null, 'unlock_hours' => $tool->unlock_hours,
            'plans' => $tool->plans->mapWithKeys(fn (ToolPlan $p) => [(string) $p->months => (float) $p->price])->all() ?: null,
            'settings' => $tool->config ?: null,
            'export_fee_enabled' => $tool->export_fee_enabled ?: null,
            'export_price' => $tool->export_price !== null ? (float) $tool->export_price : null,
            'export_formats' => $tool->export_formats ?: null,
            'export_hours' => $tool->export_fee_enabled ? $tool->export_hours : null,
        ], fn ($v) => $v !== null), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        foreach (self::CODE_FILES as $file => $key) {
            if (filled($tool->code[$key] ?? null)) {
                $zip->addFromString($file, str_replace(self::assetsUrl($tool->slug), '{{assets}}', $tool->code[$key]));
            }
        }
        $dir = self::assetsDir($tool->slug);
        if (is_dir($dir)) {
            foreach (File::allFiles($dir) as $file) {
                $zip->addFile($file->getPathname(), str_replace('\\', '/', $file->getRelativePathname()));
            }
        }
        $zip->close();

        return $path;
    }

    /**
     * Entry names (relative to the bundle root, safe) => zip index. A single top folder in the zip is allowed.
     *
     * @return array{0: array<string, int>, 1: string}
     */
    protected function entries(ZipArchive $zip): array
    {
        if ($zip->numFiles > self::MAX_FILES) {
            throw new RuntimeException(__('The bundle has too many files (most :n).', ['n' => self::MAX_FILES]));
        }
        $names = [];
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $name = str_replace('\\', '/', (string) $stat['name']);
            if (str_ends_with($name, '/') || str_starts_with($name, '__MACOSX/') || str_contains(basename($name), '.DS_Store')) {
                continue;
            }
            if (str_contains($name, '..') || str_starts_with($name, '/') || preg_match('/[^A-Za-z0-9._\/-]/', $name)) {
                throw new RuntimeException(__('Unsafe file name in the bundle: :name', ['name' => $name]));
            }
            $total += (int) $stat['size'];
            $names[$name] = $i;
        }
        if ($total > self::MAX_BYTES) {
            throw new RuntimeException(__('The bundle is too large (most 20 MB unpacked).'));
        }

        // Everything inside one folder (e.g. my-tool/tool.json): strip it.
        $prefix = '';
        if (! isset($names['tool.json'])) {
            $tops = array_unique(array_map(fn ($n) => explode('/', $n)[0], array_keys($names)));
            if (count($tops) === 1 && isset($names[$tops[0].'/tool.json'])) {
                $prefix = $tops[0].'/';
            }
        }
        $files = [];
        foreach ($names as $name => $index) {
            $files[substr($name, strlen($prefix))] = $index;
        }

        return [$files, $prefix];
    }

    protected function validate(array $manifest): array
    {
        $manifest['slug'] = Slug::ascii((string) ($manifest['slug'] ?? ''));
        $validator = Validator::make($manifest, [
            'slug' => ['required', 'string', 'max:100', 'regex:'.Slug::ASCII_PATTERN],
            'name' => ['required', 'array'],
            'name.bn' => ['nullable', 'string', 'max:150'],
            'name.en' => ['nullable', 'string', 'max:150'],
            'summary' => ['nullable', 'array'],
            'description' => ['nullable', 'array'],
            'icon' => ['nullable', 'string', 'max:40'],
            'type' => ['nullable', 'in:free,paid'],
            'requires_login' => ['nullable', 'boolean'],
            'unlock_price' => ['nullable', 'numeric', 'min:0'],
            'unlock_hours' => ['nullable', 'integer', 'min:0', 'max:87600'],
            'plans' => ['nullable', 'array'],
            'plans.*' => ['numeric', 'gt:0'],
            'export_fee_enabled' => ['nullable', 'boolean'],
            'export_price' => ['nullable', 'numeric', 'min:0'],
            'export_formats' => ['nullable', 'array'],
            'export_formats.*' => ['string', 'in:pdf,excel,word'],
            'export_hours' => ['nullable', 'integer', 'min:0', 'max:87600'],
            'settings' => ['nullable', 'array'],
        ]);
        if ($validator->fails()) {
            throw new RuntimeException('tool.json: '.$validator->errors()->first());
        }
        $data = $validator->validated();
        if (blank($data['name']['bn'] ?? null) && blank($data['name']['en'] ?? null)) {
            throw new RuntimeException(__('tool.json: the tool needs a name.'));
        }
        foreach (array_keys($data['plans'] ?? []) as $months) {
            if (! in_array((int) $months, ToolPlan::MONTHS, true)) {
                throw new RuntimeException(__('tool.json: plans can be 1, 3 or 6 months.'));
            }
        }

        return $data;
    }
}
