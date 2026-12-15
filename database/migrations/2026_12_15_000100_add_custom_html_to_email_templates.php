<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Layout style per e-mail, and custom HTML e-mails: the staff source, the inbox-ready copy made on save (inlined + sanitised) and its size.
        Schema::table('email_templates', function (Blueprint $table) {
            $table->string('style', 20)->nullable()->after('key'); // layout style; null = store default
            $table->string('align', 10)->nullable()->after('style'); // left / center; null = store default
            $table->string('theme', 10)->nullable()->after('align'); // light / dark; null = store default
            $table->boolean('html_mode')->default(false)->after('theme');
            $table->json('preheader')->nullable()->after('subject');
            $table->json('html')->nullable()->after('outro');
            $table->json('compiled')->nullable()->after('html');
            $table->unsignedInteger('size')->default(0)->after('compiled');
        });
    }

    public function down(): void
    {
        Schema::table('email_templates', function (Blueprint $table) {
            $table->dropColumn(['style', 'align', 'theme', 'html_mode', 'preheader', 'html', 'compiled', 'size']);
        });
    }
};
