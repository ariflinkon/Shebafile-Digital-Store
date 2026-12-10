<?php

use App\Models\Category;
use App\Models\Menu;
use Illuminate\Database\Migrations\Migration;

// The header main menu (Categories, Courses, Software, Deals, Free tools, Help, Blog) becomes an admin menu.
// Courses starts with the course categories as its dropdown, so new links can be added under it.
return new class extends Migration
{
    public function up(): void
    {
        // A saved first footer column gets the new Free tools link too.
        $footer = Menu::query()->where('location', 'footer_1')->first();
        if ($footer && ! collect($footer->items)->contains('target', 'tools.index')) {
            $footer->update(['items' => [...$footer->items ?? [], ['type' => 'route', 'target' => 'tools.index', 'label' => ['bn' => null, 'en' => null], 'children' => []]]]);
        }
        if (Menu::query()->where('location', 'main')->exists()) {
            return;
        }
        $courses = Category::query()->whereNull('parent_id')
            ->where(fn ($q) => $q->where('slug', 'online-courses')->orWhere('slug', 'like', '%course%'))->first();
        $links = $courses
            ? Category::query()->where('parent_id', $courses->id)->where('is_active', true)->orderBy('sort')->orderBy('id')->limit(15)->get()
                ->map(fn ($c) => ['type' => 'category', 'target' => $c->id, 'label' => ['bn' => null, 'en' => null], 'children' => []])->all()
            : [];

        Menu::query()->create(['location' => 'main', 'title' => ['bn' => null, 'en' => null], 'items' => Menu::defaultMain($links), 'is_active' => true]);
    }

    public function down(): void
    {
        Menu::query()->where('location', 'main')->delete();
    }
};
