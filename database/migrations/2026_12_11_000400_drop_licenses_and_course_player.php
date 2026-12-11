<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Everything (software, courses, files) is delivered from Google Drive links: no licence keys,
 * no on-site course player, no uploaded videos and no certificates.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['license_activations', 'licenses', 'course_certificates', 'lesson_progress', 'course_lessons', 'course_sections'] as $table) {
            Schema::dropIfExists($table);
        }

        $drop = array_values(array_filter(['has_license', 'license_activation_limit', 'license_validity_days', 'certificate_enabled'],
            fn ($column) => Schema::hasColumn('products', $column)));
        if ($drop) {
            Schema::table('products', fn (Blueprint $table) => $table->dropColumn($drop));
        }
        if (Schema::hasColumn('product_variants', 'activation_limit')) {
            Schema::table('product_variants', fn (Blueprint $table) => $table->dropColumn('activation_limit'));
        }

        DB::table('settings')->where('key', 'courses')->delete();
        if (Schema::hasTable('permissions')) {
            $ids = DB::table('permissions')->where('name', 'like', 'licenses.%')->pluck('id');
            if (Schema::hasTable('role_has_permissions')) {
                DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
                DB::table('model_has_permissions')->whereIn('permission_id', $ids)->delete();
            }
            DB::table('permissions')->whereIn('id', $ids)->delete();
        }
    }

    public function down(): void
    {
        // One-way: the features were removed.
    }
};
