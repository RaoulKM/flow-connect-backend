<?php

namespace Tests\Feature;

use App\Services\Auth\GoogleService;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GoogleTest extends TestCase
{
    use RefreshDatabase;

    private \OpenSSLAsymmetricKey $key;

    protected function setUp(): void
    {
        parent::setUp();
        config(['flow.google_client_id' => 'client.apps.googleusercontent.com']);
        $this->key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $rsa = openssl_pkey_get_details($this->key)['rsa'];
        $b64 = fn ($x) => rtrim(strtr(base64_encode($x), '+/', '-_'), '=');
        Http::fake([GoogleService::CERTS => Http::response(['keys' => [['kty' => 'RSA', 'alg' => 'RS256', 'use' => 'sig', 'kid' => 'k1', 'n' => $b64($rsa['n']), 'e' => $b64($rsa['e'])]]])]);
    }

    private function token(array $claims = []): string
    {
        return JWT::encode($claims + ['iss' => 'https://accounts.google.com', 'aud' => 'client.apps.googleusercontent.com', 'sub' => '1001', 'email' => 'boss@example.test', 'email_verified' => true, 'name' => 'Awa Boss', 'iat' => time(), 'exp' => time() + 600], $this->key, 'RS256', 'k1');
    }

    private function google(array $body)
    {
        return $this->postJson('/api/v1/auth/google', $body);
    }

    public function test_google_sign_up_then_sign_in(): void
    {
        $this->google(['credential' => $this->token()])->assertNotFound()->assertJsonPath('error.code', 'GOOGLE_NO_ACCOUNT');
        $this->google(['credential' => $this->token(), 'organization' => 'Awa SARL'])->assertCreated()
            ->assertJsonPath('data.account.name', 'Awa Boss')->assertJsonPath('data.account.role', 'COMPANY_ADMIN');
        $this->google(['credential' => $this->token()])->assertOk()->assertJsonPath('data.account.email', 'boss@example.test');
        // Sans mot de passe, la connexion par e-mail reste fermée.
        $this->postJson('/api/v1/auth/login', ['email' => 'boss@example.test', 'password' => 'n-importe-quoi'])->assertUnauthorized();
    }

    public function test_existing_account_is_linked_and_mfa_still_applies(): void
    {
        $this->postJson('/api/v1/auth/register', ['organization' => 'Demo', 'name' => 'Admin', 'email' => 'boss@example.test', 'password' => 'StrongPassword!2026'])->assertCreated();
        $this->google(['credential' => $this->token()])->assertOk();
        $this->postJson('/api/v1/auth/login', ['email' => 'boss@example.test', 'password' => 'StrongPassword!2026'])->assertOk();
        // Même e-mail, autre compte Google : refusé.
        $this->google(['credential' => $this->token(['sub' => '2002'])])->assertUnauthorized();
        \DB::table('accounts')->update(['mfa_enabled' => true, 'mfa_secret' => \Crypt::encryptString('JBSWY3DPEHPK3PXP')]);
        $this->google(['credential' => $this->token()])->assertUnauthorized()->assertJsonPath('error.code', 'MFA_REQUIRED');
    }

    public function test_untrusted_tokens_are_refused(): void
    {
        $this->google(['credential' => $this->token(), 'organization' => 'X'])->assertCreated();
        foreach ([['aud' => 'other-app'], ['iss' => 'evil.example'], ['email_verified' => false], ['exp' => time() - 60]] as $bad) {
            $this->google(['credential' => $this->token($bad)])->assertUnauthorized();
        }
        $other = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $forged = JWT::encode(['iss' => 'accounts.google.com', 'aud' => 'client.apps.googleusercontent.com', 'sub' => '1001', 'email' => 'boss@example.test', 'email_verified' => true, 'exp' => time() + 600], $other, 'RS256', 'k1');
        $this->google(['credential' => $forged])->assertUnauthorized();
        $this->google(['credential' => 'pas-un-jeton'])->assertUnauthorized();
        // Employé : jamais par Google.
        \DB::table('accounts')->update(['role' => 'EMPLOYEE']);
        $this->google(['credential' => $this->token()])->assertUnauthorized();
    }

    public function test_not_configured(): void
    {
        config(['flow.google_client_id' => null]);
        $this->google(['credential' => $this->token()])->assertStatus(503);
    }
}
