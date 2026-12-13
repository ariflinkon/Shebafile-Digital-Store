<?php

use App\Models\Menu;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The "Tools" item of the saved header menu opens the new tools mega menu (only plain links without sub-links). */
return new class extends Migration
{
    public function up(): void
    {
        $this->swap('links', 'tools');
    }

    public function down(): void
    {
        $this->swap('tools', 'links');
    }

    protected function swap(string $from, string $to): void
    {
        foreach (DB::table('menus')->where('location', 'main')->get(['id', 'items']) as $menu) {
            $items = json_decode((string) $menu->items, true) ?: [];
            $changed = false;
            foreach ($items as &$item) {
                if (($item['type'] ?? null) === 'route' && ($item['target'] ?? null) === 'tools.index'
                    && ($item['display'] ?? 'links') === $from && empty($item['children'])) {
                    $item['display'] = $to;
                    $changed = true;
                }
            }
            unset($item);
            if ($changed) {
                DB::table('menus')->where('id', $menu->id)->update(['items' => json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
            }
        }
        Menu::flush();
    }
};
