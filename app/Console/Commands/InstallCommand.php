<?php

namespace App\Console\Commands;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * One-time setup on a new server (Hostinger SSH or local):
 *   php artisan shebafile:install --email=you@shebafile.com --name="Your Name"
 * Creates the app key if missing, runs migrations, seeds roles + currencies and
 * creates (or promotes) the first admin account.
 */
class InstallCommand extends Command
{
    protected $signature = 'shebafile:install
        {--email= : Admin e-mail}
        {--name= : Admin name}
        {--password= : Admin password (prompted when omitted)}';

    protected $description = 'Install ShebaFile: migrate, seed roles and currencies, create the first admin';

    public function handle(): int
    {
        if (! config('app.key')) {
            if (! File::exists(base_path('.env'))) {
                File::copy(base_path('.env.example'), base_path('.env'));
            }
            Artisan::call('key:generate', ['--force' => true]);
            $this->info('App key generated.');
        }

        $this->call('migrate', ['--force' => true]);
        $this->call('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true]);

        $email = strtolower(trim($this->option('email') ?: text('Admin e-mail', required: true)));
        $name = $this->option('name') ?: text('Admin name', default: 'ShebaFile Admin');

        $user = User::withTrashed()->where('email', $email)->first();
        if (! $user) {
            $pass = $this->option('password') ?: password('Admin password (min 10 characters)', required: true);
            $validator = Validator::make(['password' => $pass, 'email' => $email], [
                'email' => ['email'],
                'password' => [Password::min(10)->letters()->numbers()],
            ]);
            if ($validator->fails()) {
                $this->error($validator->errors()->first());

                return self::FAILURE;
            }

            $user = new User(['name' => $name, 'email' => $email, 'password' => $pass, 'status' => User::STATUS_ACTIVE, 'source' => 'admin']);
            $user->email_verified_at = now();
            $user->save();
        } else {
            $user->restore();
            $user->update(['status' => User::STATUS_ACTIVE]);
        }

        $user->assignRole('admin');

        $this->newLine();
        $this->info("Admin ready: {$email}");
        $this->line('Admin panel: '.admin_url());
        $this->line('You will be asked to set up two-factor authentication at the first sign-in.');
        $this->line('Next: php artisan optimize');

        return self::SUCCESS;
    }
}
