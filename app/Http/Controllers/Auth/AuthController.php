<?php

namespace App\Http\Controllers\Auth;

use App\Services\Auth\AuthService;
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
        $open = DB::table('platform_settings')->where('key', 'registration_open')->value('value');
        if ($open !== null && ! json_decode($open, true)) {
            Api::fail('forbidden', 403);
        }
        $v = $r->validate([
            'organization' => 'required|string|max:150',
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:190',
            'password' => 'required|string|min:12|max:128',
            'timezone' => 'sometimes|timezone',
            'locale' => 'sometimes|in:fr,en',
        ]);
        $result = DB::transaction(function () use ($v) {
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
                'password' => Hash::make($v['password']),
                'status' => 'ACTIVE',
            ]);
            Store::event($org, 'org_created');

            return $this->auth->token(DB::table('accounts')->find($id));
        });

        return Api::ok($result, 'created', 201);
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
