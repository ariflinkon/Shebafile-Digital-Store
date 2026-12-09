<?php

namespace App\Console\Commands;

use App\Support\Permissions\RoleSynchronizer;
use Illuminate\Console\Command;

class SyncRolesCommand extends Command
{
    protected $signature = 'shebafile:sync-roles {--reset : Also reset built-in roles to their default permissions}';

    protected $description = 'Create missing permissions and built-in roles (Admin, Manager, Support, Content Editor, Accountant, Customer)';

    public function handle(RoleSynchronizer $sync): int
    {
        $result = $sync->sync((bool) $this->option('reset'));
        $this->info("Permissions: {$result['permissions']}. New roles: ".(implode(', ', $result['roles_created']) ?: 'none').'.');

        return self::SUCCESS;
    }
}
