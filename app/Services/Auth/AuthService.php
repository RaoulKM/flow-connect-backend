<?php

namespace App\Services\Auth;

use App\Services\HR\PermissionService;
use App\Support\Api;
use App\Support\Store;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class AuthService
{
    public function token(object $a): array
    {
        $raw = Store::secret();
        Store::add('sessions', [
            'account_id' => $a->id,
            'token_digest' => Store::digest($raw),
            'expires_at' => now()->addHours(config('flow.session_hours')),
        ]);

        return [
            'permissions' => app(PermissionService::class)->permissions($a),
            'token' => $raw,
            'token_type' => 'Bearer',
            'expires_in' => config('flow.session_hours') * 3600,
            'account' => $this->profile($a),
        ];
    }

    public function profile(object $a): array
    {
        return array_intersect_key((array) $a, array_flip(['id', 'org_id', 'name', 'role', 'category', 'employee_no', 'status', 'email', 'phone', 'locale', 'mfa_enabled']));
    }

    public function code(string $account, string $org): string
    {
        $code = 'FC-'.strtoupper(Store::secret());
        Store::add('flow_credentials', [
            'org_id' => $org,
            'account_id' => $account,
            'digest' => Store::digest($code),
            'ciphertext' => Crypt::encryptString($code),
        ]);

        return $code;
    }

    public function byCode(string $code): object
    {
        $credential = DB::table('flow_credentials')->where('digest', Store::digest(strtoupper(trim($code))))->first();
        $a = $credential ? DB::table('accounts')->where('id', $credential->account_id)->first() : null;
        if (! $a || ! in_array($a->status, ['INVITED', 'ACTIVE'], true) || ! DB::table('organizations')->where('id', $a->org_id)->where('status', 'ACTIVE')->exists()) {
            Api::fail('unauthenticated', 401);
        }

        return $a;
    }
}
