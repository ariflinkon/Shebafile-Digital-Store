<?php

use App\Models\Menu;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Tools become database records: free or paid, one-time unlock and 1/3/6-month plans, uploaded tool bundles. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tools', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 100)->unique();
            $table->json('name');
            $table->json('summary')->nullable();
            $table->json('description')->nullable();
            $table->string('icon', 40)->default('calc');
            $table->string('source', 16)->default('builtin'); // builtin (view in the code) | bundle (HTML/JS/CSS from the admin)
            $table->string('type', 16)->default('free');      // free | paid (summary free, details locked)
            $table->boolean('requires_login')->default(true);
            $table->decimal('unlock_price', 10, 2)->nullable();
            $table->unsignedInteger('unlock_hours')->default(24); // 0 = never expires
            $table->boolean('is_active')->default(true);
            $table->boolean('is_featured')->default(false);
            $table->integer('sort_order')->default(0);
            $table->json('code')->nullable();   // bundle: markup, premium, script, style
            $table->json('config')->nullable();
            $table->timestamps();
        });

        Schema::create('tool_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tool_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('months');
            $table->decimal('price', 10, 2);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['tool_id', 'months']);
        });

        Schema::create('tool_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tool_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tool_plan_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('months');
            $table->decimal('amount', 10, 2)->default(0);
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'tool_id', 'ends_at']);
        });

        Schema::create('tool_unlocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tool_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 10, 2)->default(0);
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'tool_id']);
        });

        $both = fn (string $key) => json_encode(['bn' => __($key, [], 'bn'), 'en' => __($key, [], 'en')], JSON_UNESCAPED_UNICODE);
        $now = now();
        $tools = [
            ['land-converter', 'ruler', 'free', null, true],
            ['income-tax', 'calc', 'free', null, true],
            ['age-calculator', 'clock', 'free', null, false],
            ['taka-in-words', 'pen', 'free', null, false],
            ['construction-cost', 'hammer', 'paid', 50, true],
            ['loan-emi', 'wallet', 'paid', 50, false],
        ];
        foreach ($tools as $i => [$slug, $icon, $type, $unlock, $featured]) {
            $id = DB::table('tools')->insertGetId([
                'slug' => $slug,
                'name' => $both("store.tools.list.$slug.name"),
                'summary' => $both("store.tools.list.$slug.text"),
                'icon' => $icon,
                'source' => 'builtin',
                'type' => $type,
                'requires_login' => true,
                'unlock_price' => $unlock,
                'unlock_hours' => 24,
                'is_active' => true,
                'is_featured' => $featured,
                'sort_order' => $i + 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            if ($type === 'paid') {
                foreach ([1 => 99, 3 => 249, 6 => 449] as $months => $price) {
                    DB::table('tool_plans')->insert(['tool_id' => $id, 'months' => $months, 'price' => $price, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
                }
            }
        }

        if (Schema::hasTable('menus')) {
            $this->renameMenuItems();
        }
    }

    /** Menu items that still say "Free tools" now say "Tools" (paid tools live there too). */
    protected function renameMenuItems(): void
    {
        foreach (DB::table('menus')->get(['id', 'items']) as $menu) {
            $items = json_decode((string) $menu->items, true);
            if (! is_array($items)) {
                continue;
            }
            $changed = false;
            array_walk_recursive($items, function (&$value, $key) use (&$changed) {
                $new = ['ফ্রি টুলস' => 'টুলস', 'Free tools' => 'Tools'][$value] ?? null;
                if (in_array($key, ['bn', 'en'], true) && is_string($value) && $new) {
                    $value = $new;
                    $changed = true;
                }
            });
            if ($changed) {
                DB::table('menus')->where('id', $menu->id)->update(['items' => json_encode($items, JSON_UNESCAPED_UNICODE)]);
            }
        }
        Menu::flush();
    }

    public function down(): void
    {
        Schema::dropIfExists('tool_unlocks');
        Schema::dropIfExists('tool_subscriptions');
        Schema::dropIfExists('tool_plans');
        Schema::dropIfExists('tools');
    }
};
