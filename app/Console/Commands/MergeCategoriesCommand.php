<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Redirect;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Tidies the category tree with a plan file: creates the new categories (Bangla + English names), moves the
 * products of each old category into its new one, points the old category links at the new ones (301) and
 * removes the old categories. No product is deleted. Always look at --dry-run first.
 */
class MergeCategoriesCommand extends Command
{
    protected $signature = 'shebafile:merge-categories
        {--plan= : JSON plan file (default database/data/category-merge-plan.json)}
        {--dry-run : Only show what would change}';

    protected $description = 'Merge duplicate categories into a clean bilingual tree (see the plan file)';

    /** @var Collection<int, Category> */
    protected Collection $all;

    protected array $paths = [];

    public function handle(): int
    {
        $file = $this->option('plan') ?: database_path('data/category-merge-plan.json');
        $plan = json_decode((string) @file_get_contents($file), true);
        if (! is_array($plan['categories'] ?? null)) {
            $this->error("Plan not found or not valid JSON: {$file}");

            return self::FAILURE;
        }

        $this->all = Category::query()->get()->keyBy('id');
        foreach ($this->all as $category) {
            foreach ($this->pathsOf($category) as $path) {
                $this->paths[$this->norm($path)] = $category->id;
            }
        }

        $dry = (bool) $this->option('dry-run');
        $rows = [];
        $used = [];
        $missing = [];

        $run = function () use ($plan, $dry, &$rows, &$used, &$missing) {
            foreach ($plan['categories'] as $i => $root) {
                $this->place($root, null, $i, $dry, $rows, $used, $missing);
            }

            foreach ((array) ($plan['remove_if_empty'] ?? []) as $path) {
                $id = $this->paths[$this->norm($path)] ?? null;
                if (! $id || in_array($id, $used, true)) {
                    continue;
                }
                $category = $this->all[$id];
                $products = $category->products()->count();
                $children = Category::query()->where('parent_id', $id)->whereNotIn('id', $used)->count();
                if ($products === 0 && $children === 0) {
                    $rows[] = [$path, '(removed: empty)', 0];
                    $dry || $category->delete();
                } else {
                    $rows[] = [$path, "(kept: {$products} products, {$children} sub-categories left — sort by hand)", $products];
                }
            }
        };

        $dry ? $run() : DB::transaction($run);

        $this->table(['Old category', 'Goes to', 'Products'], $rows);
        if ($missing) {
            $this->warn('Not found on this site (skipped): '.implode(' | ', array_unique($missing)));
        }
        $left = Category::query()->whereNotIn('id', $used)->get()->filter(fn (Category $c) => ! $this->isPlanned($c, $plan));
        if ($left->isNotEmpty()) {
            $this->line('Categories not in the plan (left as they are): '.$left->map(fn ($c) => $this->pathsOf($c)[0])->join(' | '));
        }
        $this->info($dry ? 'Dry run: nothing was changed.' : 'Done. Old category links now redirect to the new ones.');

        return self::SUCCESS;
    }

    protected function place(array $node, ?Category $parent, int $sort, bool $dry, array &$rows, array &$used, array &$missing): ?Category
    {
        $sources = collect((array) ($node['from'] ?? []))->mapWithKeys(fn ($p) => [$p => $this->paths[$this->norm($p)] ?? null]);
        $missing = array_merge($missing, $sources->filter(fn ($id) => $id === null)->keys()->all());
        $sourceIds = $sources->filter()->unique()->values()->reject(fn ($id) => in_array($id, $used, true))->all();

        // Reuse the first old category as the new one (keeps its image and SEO), else an existing one with the same name.
        $target = $this->all->first(fn (Category $c) => in_array($node['bn'], (array) $c->name, true) && $c->parent_id === $parent?->id && ! in_array($c->id, $used, true))
            ?? (isset($sourceIds[0]) ? $this->all[$sourceIds[0]] : null);
        $label = ($parent ? t($parent->name, 'bn').' > ' : '').$node['bn'].' / '.$node['en'];

        if ($dry) {
            $target ??= new Category(['name' => ['bn' => $node['bn'], 'en' => $node['en']]]);
        } else {
            $target ??= new Category;
            $target->fill(['name' => ['bn' => $node['bn'], 'en' => $node['en']], 'parent_id' => $parent?->id, 'sort' => $sort, 'is_active' => true]);
            $target->slug = $this->slugFor($node['en'], $target);
            $target->save();
        }
        if ($target->exists) {
            $used[] = $target->id;
        }

        foreach ($sourceIds as $id) {
            $old = $this->all[$id];
            $count = $old->products()->count();
            $rows[] = [$this->pathsOf($old)[0], $label, $count];
            if ($old->is($target)) {
                continue;
            }
            $used[] = $old->id;
            if (! $dry) {
                $target->products()->syncWithoutDetaching($old->products()->get(['products.id'])->mapWithKeys(fn ($p) => [$p->id => ['is_primary' => (bool) $p->pivot->is_primary]])->all());
                $old->products()->detach();
                Category::query()->where('parent_id', $old->id)->update(['parent_id' => $target->id]);
                Redirect::point(Category::path($old->slug), Category::path($target->slug), 'auto');
                $old->delete();
            }
        }
        if (! $sourceIds) {
            $rows[] = ['(new)', $label, 0];
        }

        foreach ((array) ($node['children'] ?? []) as $i => $child) {
            $this->place($child, $target, $i, $dry, $rows, $used, $missing);
        }

        return $target;
    }

    protected function slugFor(string $en, Category $category): string
    {
        $slug = Str::slug($en) ?: 'category';
        $taken = Category::query()->where('slug', $slug)->whereKeyNot($category->getKey())->exists();
        if ($taken) {
            // The other one is being merged away later in this run; free the slug by renaming it now.
            $other = Category::query()->where('slug', $slug)->first();
            $other->slug = $slug.'-old-'.$other->id;
            $other->saveQuietly();
        }

        return $slug;
    }

    /** Every way to write this category's path: Bangla names, English names. */
    protected function pathsOf(Category $category): array
    {
        $chain = [$category];
        $p = $this->all[$category->parent_id] ?? null;
        $guard = 0;
        while ($p && $guard++ < 5) {
            array_unshift($chain, $p);
            $p = $this->all[$p->parent_id] ?? null;
        }
        $paths = [];
        foreach (['bn', 'en'] as $locale) {
            $paths[] = collect($chain)->map(fn (Category $c) => ((array) $c->name)[$locale] ?? t($c->name))->join(' > ');
        }

        return array_values(array_unique(array_filter($paths)));
    }

    protected function isPlanned(Category $category, array $plan): bool
    {
        return in_array($category->id, array_map(fn ($p) => $this->paths[$this->norm($p)] ?? 0, (array) ($plan['remove_if_empty'] ?? [])), true);
    }

    protected function norm(string $path): string
    {
        return mb_strtolower(preg_replace('/\s*(>|›)\s*/u', '>', trim($path)));
    }
}
