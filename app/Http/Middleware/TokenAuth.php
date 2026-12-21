<?php

namespace App\Http\Middleware;

use App\Services\HR\PermissionService;
use App\Support\Api;
use App\Support\Store;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TokenAuth
{
    public function handle(Request $r, Closure $next, string ...$roles)
    {
        $raw = $r->bearerToken();
        if (! $raw) {
            Api::fail('unauthenticated', 401);
        }
        $s = DB::table('sessions')->where('token_digest', Store::digest($raw))->whereNull('revoked_at')->where('expires_at', '>', now())->first();
        if (! $s) {
            Api::fail('unauthenticated', 401);
        }
        $actor = DB::table('accounts')->where('id', $s->account_id)->where('status', 'ACTIVE')->first();
        if (! $actor) {
            Api::fail('unauthenticated', 401);
        }
        if ($actor->org_id && ! DB::table('organizations')->where('id', $actor->org_id)->where('status', 'ACTIVE')->exists()) {
            Api::fail('forbidden', 403);
        }
        if ($roles && ! in_array($actor->role, $roles, true)) {
            Api::fail('forbidden', 403);
        }
        app(PermissionService::class)->check($r, $actor);
        $r->attributes->set('actor', $actor);
        $r->attributes->set('session', $s);

        return $next($r);
    }
}
