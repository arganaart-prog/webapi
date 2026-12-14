<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class MakeCatalogAdmin extends Command
{
    protected $signature = 'catalog:make-admin {email?}';

    protected $description = 'Create an admin user or promote an existing user for the catalog dashboard';

    public function handle(): int
    {
        $email = $this->argument('email') ?: $this->ask('Admin email');
        if (!is_string($email) || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->error('Enter a valid email address.');

            return self::FAILURE;
        }

        $user = User::where('email', $email)->first();

        if ($user && !$this->confirm("Promote {$user->email} to catalog admin?")) {
            return self::FAILURE;
        }

        if (!$user) {
            $name = $this->ask('Admin name');
            $password = $this->secret('Password (minimum 12 characters)');
            $passwordConfirmation = $this->secret('Confirm password');

            if (!is_string($password)
                || strlen($password) < 12
                || !is_string($passwordConfirmation)
                || !hash_equals($password, $passwordConfirmation)) {
                $this->error('Password confirmation must match and contain at least 12 characters.');

                return self::FAILURE;
            }

            $user = new User([
                'name' => $name,
                'email' => $email,
                'password' => Hash::make($password),
            ]);
        }

        $user->role = 'admin';
        $user->save();

        $this->info("Catalog admin access enabled for {$user->email}.");

        return self::SUCCESS;
    }
}
