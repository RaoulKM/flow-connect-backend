<?php

namespace App\Console\Commands;

use App\Support\Store;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class CreateAdmin extends Command
{
    protected $signature = 'flow:create-admin {email}';

    protected $description = 'Provision a platform administrator locally';

    public function handle(): int
    {
        $email = strtolower($this->argument('email'));
        $password = $this->secret('Password (min 12 characters)');
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen((string) $password) < 12) {
            $this->error('Invalid input');

            return self::FAILURE;
        }
        Store::add('accounts', [
            'role' => 'SUPER_ADMIN',
            'name' => 'Platform administrator',
            'email' => $email,
            'password' => Hash::make($password),
            'status' => 'ACTIVE',
        ]);
        $this->info('Administrator created');

        return self::SUCCESS;
    }
}
