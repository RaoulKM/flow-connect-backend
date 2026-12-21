<?php

namespace App\Http\Controllers\Terminal;

use App\Services\Terminal\QrService;
use App\Support\Api;
use App\Support\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TerminalController
{
    private function station(Request $r): object
    {
        $token = $r->bearerToken();
        if (! $token) {
            Api::fail('unauthenticated', 401);
        }$s = DB::table('qr_stations')->where('device_digest', Store::digest($token))->where('status', 'ACTIVE')->first();
        if (! $s || ! DB::table('organizations')->where('id', $s->org_id)->where('status', 'ACTIVE')->exists()) {
            Api::fail('unauthenticated', 401);
        }

        return $s;
    }

    public function current(Request $r, QrService $qr)
    {
        $s = $this->station($r);

        return Api::ok([
            'payload' => $qr->payload($s),
            'mode' => $s->mode,
            'expires_in' => $s->mode === 'DYNAMIC' ? 30 - time() % 30 : null,
        ])->header('Cache-Control', 'no-store');
    }

    public function image(Request $r, QrService $qr)
    {
        return response($qr->png($this->station($r)), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'no-store']);
    }
}
