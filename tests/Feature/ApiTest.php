<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_localized_invalid_code(): void
    {
        $this->postJson('/api/v1/auth/flow/login', ['code' => 'wrong'], ['X-Locale' => 'en'])->assertStatus(401)->assertJsonPath('error.code', 'UNAUTHENTICATED')->assertJsonPath('error.message', 'Authentication required or invalid credentials.');
    }

    public function test_tenant_boundary(): void
    {
        $register = fn ($email) => $this->postJson('/api/v1/auth/register', [
            'organization' => 'Demo',
            'name' => 'Admin',
            'email' => $email,
            'password' => 'StrongPassword!2026',
        ])->assertCreated()->json('data.token');
        $a = $register('a@example.test');
        $b = $register('b@example.test');
        $site = $this->withToken($a)->postJson('/api/v1/company/sites', [
            'name' => 'Site',
            'timezone' => 'Africa/Douala',
        ])->assertCreated()->json('data.id');
        $id = $this->withToken($a)->postJson('/api/v1/company/employees', [
            'name' => 'Test',
            'category' => 'STAFF',
            'site_ids' => [$site],
        ])->assertCreated()->json('data.id');
        $this->withToken($b)->getJson('/api/v1/company/employees/'.$id)->assertNotFound();
        $this->withToken($b)->postJson('/api/v1/company/employees', [
            'name' => 'Test',
            'category' => 'STAFF',
            'site_ids' => [$site],
        ])->assertNotFound();
    }
}
