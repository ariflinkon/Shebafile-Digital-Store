<?php

use App\Marketing\DefaultMarketing;
use Illuminate\Database\Migrations\Migration;

// Ready-made templates, segments and (switched-off) automations. Sends nothing.
return new class extends Migration
{
    public function up(): void
    {
        DefaultMarketing::install();
    }

    public function down(): void {}
};
