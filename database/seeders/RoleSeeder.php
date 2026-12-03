<?php

namespace Database\Seeders;

use App\Support\Permissions\RoleSynchronizer;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        app(RoleSynchronizer::class)->sync();
    }
}
