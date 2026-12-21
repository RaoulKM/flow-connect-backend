<?php

namespace App\Http\Controllers\Auth;

use App\Services\Auth\MfaService;
use App\Support\Api;
use App\Support\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class SecurityController
{
    public function setup(Request $r, MfaService $mfa)
    {
        $a = Store::actor($r);
        $v = $r->validate(['password' => 'required|string']);
        if (! $a->password || ! Hash::check($v['password'], $a->password) || $a->mfa_enabled) {
            Api::fail('forbidden', 403);
        }$s = $mfa->generate();
        DB::table('accounts')->where('id', $a->id)->update(['mfa_secret' => Crypt::encryptString($s)]);

        return Api::ok([
            'secret' => $s,
            'uri' => 'otpauth://totp/FlowConnect:'.rawurlencode($a->email).'?secret='.$s.'&issuer=FlowConnect',
        ])->header('Cache-Control', 'no-store');
    }

    public function enable(Request $r, MfaService $mfa)
    {
        $a = Store::actor($r);
        $v = $r->validate(['otp' => 'required|string|size:6']);
        if (! $a->mfa_secret || ! $mfa->verify(Crypt::decryptString($a->mfa_secret), $v['otp'])) {
            Api::fail('mfa_invalid', 401);
        }DB::table('accounts')->where('id', $a->id)->update(['mfa_enabled' => true]);
        DB::table('sessions')->where('account_id', $a->id)->where('id', '!=', $r->attributes->get('session')->id)->update(['revoked_at' => now()]);

        return Api::ok();
    }

    public function locale(Request $r)
    {
        $v = $r->validate(['locale' => 'required|in:fr,en']);
        DB::table('accounts')->where('id', Store::actor($r)->id)->update($v);

        return Api::ok();
    }
}
