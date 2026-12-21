<?php

namespace Database\Seeders;

use App\Support\Store;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing') || ! config('flow.demo')) {
            return;
        }
        if (! DB::table('accounts')->where('email', 'admin@example.test')->exists()) {
            Store::add('accounts', [
                'role' => 'SUPER_ADMIN',
                'name' => 'Demo Admin',
                'email' => 'admin@example.test',
                'password' => Hash::make('FlowDemo!2026-Change'),
                'status' => 'ACTIVE',
            ]);
        }
        if (! DB::table('plans')->where('code', 'DEMO')->exists()) {
            Store::add('plans', [
                'code' => 'DEMO',
                'name' => 'Demo only',
                'price_minor' => 0,
                'currency' => 'XAF',
                'max_members' => 100,
                'max_sites' => 10,
                'dynamic' => true,
            ]);
        }
    }
}
