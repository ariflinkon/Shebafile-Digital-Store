<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Custom HTML e-mails: the staff source, the inbox-ready copy made on save (inlined + sanitised) and its size.
        Schema::table('email_templates', function (Blueprint $table) {
            $table->boolean('html_mode')->default(false)->after('key');
            $table->json('preheader')->nullable()->after('subject');
            $table->json('html')->nullable()->after('outro');
            $table->json('compiled')->nullable()->after('html');
            $table->unsignedInteger('size')->default(0)->after('compiled');
        });
    }

    public function down(): void
    {
        Schema::table('email_templates', function (Blueprint $table) {
            $table->dropColumn(['html_mode', 'preheader', 'html', 'compiled', 'size']);
        });
    }
};
