<?php

use App\Marketing\DefaultMarketing;
use App\Models\MessageTemplate;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Marketing e-mails use the branded layouts too: layout/alignment/version, preheader, custom HTML and its inbox-ready copy.
        Schema::table('message_templates', function (Blueprint $table) {
            $table->string('style', 20)->nullable()->after('channel'); // null = store default
            $table->string('align', 10)->nullable()->after('style');
            $table->string('theme', 10)->nullable()->after('align');
            $table->boolean('html_mode')->default(false)->after('theme');
            $table->json('preheader')->nullable()->after('subject');
            $table->json('html')->nullable()->after('body');
            $table->json('compiled')->nullable()->after('html');
            $table->unsignedInteger('size')->default(0)->after('compiled');
        });

        // The ready-made e-mails get their own look (only where staff have not picked one).
        foreach (DefaultMarketing::templates() as $t) {
            if (($t['channel'] ?? null) === 'email' && isset($t['style'])) {
                DB::table('message_templates')->where('name', $t['name'])->whereNull('style')
                    ->update(['style' => $t['style'], 'align' => $t['align'] ?? null]);
            }
        }
        // A ready-made custom-HTML e-mail to start from.
        $thanks = DefaultMarketing::templates()['thanks_email'];
        MessageTemplate::query()->firstOrCreate(['name' => $thanks['name']], $thanks);
    }

    public function down(): void
    {
        Schema::table('message_templates', function (Blueprint $table) {
            $table->dropColumn(['style', 'align', 'theme', 'html_mode', 'preheader', 'html', 'compiled', 'size']);
        });
    }
};
