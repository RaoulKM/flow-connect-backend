<?php

namespace App\Http\Controllers\Auth;

use App\Services\Auth\AuthService;
use App\Services\Auth\GoogleService;
use App\Services\Auth\MfaService;
use App\Support\Api;
use App\Support\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthController
{
    public function __construct(private AuthService $auth) {}

    public function register(Request $r)
    {
        $this->registrationOpen();
        $v = $r->validate([
            'organization' => 'required|string|max:150',
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:190',
            'password' => 'required|string|min:12|max:128',
            'timezone' => 'sometimes|timezone',
            'locale' => 'sometimes|in:fr,en',
        ]);

        return Api::ok($this->createCompany(['password' => Hash::make($v['password'])] + $v), 'created', 201);
    }

    /** Connexion, ou création de l'entreprise si organization est fourni, avec un jeton Google. */
    public function google(Request $r, GoogleService $google)
    {
        $v = $r->validate([
            'credential' => 'required|string|max:4096',
            'otp' => 'nullable|string|size:6',
            'organization' => 'sometimes|string|max:150',
            'timezone' => 'sometimes|timezone',
            'locale' => 'sometimes|in:fr,en',
        ]);
        $g = $google->verify($v['credential']);
        $a = DB::table('accounts')->where('google_sub', $g->sub)->first() ?? DB::table('accounts')->where('email', $g->email)->first();
        if ($a?->google_sub && $a->google_sub !== $g->sub) {
            Api::fail('unauthenticated', 401); // E-mail déjà lié à un autre compte Google.
        }
        if (! $a) {
            if (! isset($v['organization'])) {
                Api::fail('google_no_account', 404);
            }
            $this->registrationOpen();

            return Api::ok($this->createCompany(['name' => $g->name ?? strstr($g->email, '@', true), 'email' => $g->email, 'password' => null, 'google_sub' => $g->sub] + $v), 'created', 201);
        }
        if (! in_array($a->role, ['COMPANY_ADMIN', 'HR', 'SUPER_ADMIN'], true) || $a->status !== 'ACTIVE' || ($a->org_id && ! DB::table('organizations')->where('id', $a->org_id)->where('status', 'ACTIVE')->exists())) {
            Api::fail('unauthenticated', 401);
        }
        app(MfaService::class)->require($a, $v['otp'] ?? null);
        if (! $a->google_sub) {
            // Google garantit cet e-mail (email_verified) : le compte existant lui est désormais lié.
            DB::table('accounts')->where('id', $a->id)->update(['google_sub' => $g->sub, 'updated_at' => now()]);
        }

        return Api::ok($this->auth->token($a), 'login');
    }

    private function registrationOpen(): void
    {
        $open = DB::table('platform_settings')->where('key', 'registration_open')->value('value');
        if ($open !== null && ! json_decode($open, true)) {
            Api::fail('forbidden', 403);
        }
    }

    /** Entreprise et son administrateur ; password est déjà haché, ou null pour un compte Google. */
    private function createCompany(array $v): array
    {
        return DB::transaction(function () use ($v) {
            $org = Store::add('organizations', [
                'code' => strtoupper(bin2hex(random_bytes(8))),
                'name' => $v['organization'],
                'timezone' => $v['timezone'] ?? 'Africa/Douala',
                'locale' => $v['locale'] ?? 'fr',
            ]);
            $id = Store::add('accounts', [
                'identity_id' => Store::identity($v['email']),
                'org_id' => $org,
                'role' => 'COMPANY_ADMIN',
                'name' => $v['name'],
                'email' => strtolower($v['email']),
                'password' => $v['password'],
                'google_sub' => $v['google_sub'] ?? null,
                'status' => 'ACTIVE',
            ]);
            Store::event($org, 'org_created');

            return $this->auth->token(DB::table('accounts')->find($id));
        });
    }

    public function login(Request $r)
    {
        $v = $r->validate([
            'email' => 'required|email',
            'password' => 'required|string|max:128',
            'otp' => 'nullable|string|size:6',
        ]);
        $a = DB::table('accounts')->where('email', strtolower($v['email']))->whereIn('role', ['COMPANY_ADMIN', 'HR', 'SUPER_ADMIN'])->where('status', 'ACTIVE')->first();
        if (! $a || ! $a->password || ! Hash::check($v['password'], $a->password) || ($a->org_id && ! DB::table('organizations')->where('id', $a->org_id)->where('status', 'ACTIVE')->exists())) {
            Api::fail('unauthenticated', 401);
        }
        app(MfaService::class)->require($a, $v['otp'] ?? null);

        return Api::ok($this->auth->token($a), 'login');
    }

    public function identify(Request $r)
    {
        $a = $this->auth->byCode($r->validate(['code' => 'required|string|max:100'])['code']);

        return Api::ok([
            'account' => $this->auth->profile($a),
            'organization' => DB::table('organizations')->where('id', $a->org_id)->value('name'),
        ]);
    }

    public function activate(Request $r)
    {
        $code = $r->validate(['code' => 'required|string|max:100'])['code'];

        return Api::ok(DB::transaction(function () use ($code) {
            $a = $this->auth->byCode($code);
            $a = DB::table('accounts')->where('id', $a->id)->lockForUpdate()->first();
            if (! in_array($a->status, ['INVITED', 'ACTIVE'], true)) {
                Api::fail('unauthenticated', 401);
            }
            if ($a->status === 'INVITED') {
                DB::table('accounts')->where('id', $a->id)->update(['status' => 'ACTIVE', 'updated_at' => now()]);
                Store::event($a->org_id, 'account_activated', $a->id);
                $a->status = 'ACTIVE';
            }

            return $this->auth->token($a);
        }), 'login');
    }

    public function flowLogin(Request $r)
    {
        $a = $this->auth->byCode($r->validate(['code' => 'required|string|max:100'])['code']);
        if ($a->status !== 'ACTIVE') {
            Api::fail('not_invited', 403);
        }

        return Api::ok($this->auth->token($a), 'login');
    }

    public function me(Request $r)
    {
        return Api::ok($this->auth->profile(Store::actor($r)));
    }

    public function logout(Request $r)
    {
        DB::table('sessions')->where('id', $r->attributes->get('session')->id)->update(['revoked_at' => now()]);

        return Api::ok();
    }

    public function refresh(Request $r)
    {
        return DB::transaction(function () use ($r) {
            $s = DB::table('sessions')->where('id', $r->attributes->get('session')->id)->lockForUpdate()->first();
            if ($s->revoked_at) {
                Api::fail('unauthenticated', 401);
            }DB::table('sessions')->where('id', $s->id)->update(['revoked_at' => now()]);

            return Api::ok($this->auth->token(Store::actor($r)));
        });
    }
}
