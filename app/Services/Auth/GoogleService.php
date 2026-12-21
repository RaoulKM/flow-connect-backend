<?php

namespace App\Services\Auth;

use App\Support\Api;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Vérifie le jeton « Se connecter avec Google » reçu du navigateur. */
class GoogleService
{
    public const CERTS = 'https://www.googleapis.com/oauth2/v3/certs';

    /** @return object{sub: string, email: string, name: ?string} */
    public function verify(string $credential): object
    {
        $client = config('flow.google_client_id');
        if (! $client) {
            Api::fail('configuration', 503);
        }
        try {
            // Google change ses clés quelques fois par an : une heure de cache suffit.
            $keys = Cache::remember('google-certs', 3600, fn () => Http::timeout(5)->get(self::CERTS)->throw()->json());
            $claims = JWT::decode($credential, JWK::parseKeySet($keys));
        } catch (Throwable) {
            Api::fail('unauthenticated', 401);
        }
        if (($claims->aud ?? null) !== $client || ! in_array($claims->iss ?? null, ['accounts.google.com', 'https://accounts.google.com'], true)
            || ($claims->email_verified ?? false) !== true || empty($claims->sub) || empty($claims->email)) {
            Api::fail('unauthenticated', 401);
        }

        return (object) ['sub' => (string) $claims->sub, 'email' => strtolower($claims->email), 'name' => $claims->name ?? null];
    }
}
