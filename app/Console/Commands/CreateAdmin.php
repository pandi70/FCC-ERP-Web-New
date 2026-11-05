<?php

namespace App\Console\Commands;

use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

#[Signature('fcc:create-admin {username?} {--name=} {--empcode=}')]
#[Description('Create (or reset) an Administrator login for the web ERP')]
class CreateAdmin extends Command
{
    public function handle(): int
    {
        $this->call('db:seed', ['--class' => PermissionSeeder::class, '--force' => true]);

        $username = $this->argument('username') ?? text('Username', required: true);
        $name = $this->option('name') ?? text('Full name', required: true);
        $plain = password('Password (min 8 characters, letters and numbers)', required: true);

        $validator = Validator::make(
            ['username' => $username, 'password' => $plain],
            ['username' => ['alpha_dash', 'max:50'], 'password' => [Password::min(8)->letters()->numbers()]],
        );
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = User::query()->firstOrNew(['username' => $username]);
        $user->fill([
            'name' => $name,
            'empcode' => $this->option('empcode') ?: $user->empcode,
            'is_active' => true,
        ]);
        $user->password = $plain;
        $user->save();
        $user->assignRole(config('fcc.admin_role'));

        $this->info("Administrator \"{$username}\" is ready. Log in at ".route('login'));

        return self::SUCCESS;
    }
}
