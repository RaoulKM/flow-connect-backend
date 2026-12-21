<?php

namespace App\Http\Controllers\Company;

use App\Services\Company\BillingService;
use App\Services\Terminal\PosterService;
use App\Services\Terminal\QrService;
use App\Support\Api;
use App\Support\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

class QrController
{
    public function __construct(private QrService $qr) {}

    public function index(Request $r)
    {
        return Api::ok(Store::page(Store::scoped($r, 'qr_stations')->select('id', 'site_id', 'mode', 'status', 'created_at')));
    }

    public function create(Request $r)
    {
        $v = $r->validate(['site_id' => 'required|uuid', 'mode' => 'required|in:STATIC,DYNAMIC']);
        Store::get($r, 'sites', $v['site_id']);
        if ($v['mode'] === 'DYNAMIC') {
            app(BillingService::class)->entitled(Store::org($r), 'dynamic');
        }
        $token = Store::secret();
        $id = Store::add('qr_stations', [
            'org_id' => Store::org($r),
            'device_digest' => Store::digest($token),
            'secret_seed' => Crypt::encryptString(Store::secret()),
        ] + $v);
        Store::event(Store::org($r), 'qr_configured');

        return Api::ok(['id' => $id, 'terminal_token' => $token], 'created', 201)->header('Cache-Control', 'no-store');
    }

    public function update(Request $r, string $id)
    {
        Store::get($r, 'qr_stations', $id);
        $v = $r->validate(['mode' => 'sometimes|in:STATIC,DYNAMIC', 'status' => 'sometimes|in:ACTIVE,DISABLED']);
        if (($v['mode'] ?? null) === 'DYNAMIC') {
            app(BillingService::class)->entitled(Store::org($r), 'dynamic');
        }Store::scoped($r, 'qr_stations')->where('id', $id)->update($v + [
            'secret_seed' => Crypt::encryptString(Store::secret()),
            'updated_at' => now(),
        ]);

        return Api::ok(null, 'updated');
    }

    /** Jeton perdu : seule son empreinte est gardée, on en crée donc un autre. Le QR et les affiches ne changent pas. */
    public function rotateToken(Request $r, string $id)
    {
        Store::get($r, 'qr_stations', $id);
        $token = Store::secret();
        Store::scoped($r, 'qr_stations')->where('id', $id)->update(['device_digest' => Store::digest($token), 'updated_at' => now()]);
        Store::audit($r, 'terminal_token_rotated', 'qr_stations', $id);

        return Api::ok(['terminal_token' => $token], 'updated')->header('Cache-Control', 'no-store');
    }

    public function current(Request $r, string $id)
    {
        $s = Store::get($r, 'qr_stations', $id);
        if ($s->status !== 'ACTIVE') {
            Api::fail('qr_invalid');
        }

        return Api::ok([
            'payload' => $this->qr->payload($s),
            'mode' => $s->mode,
            'expires_in' => $s->mode === 'DYNAMIC' ? 30 - time() % 30 : null,
        ])->header('Cache-Control', 'no-store');
    }

    public function poster(Request $r, string $id, PosterService $posters)
    {
        $s = Store::get($r, 'qr_stations', $id);
        if ($s->status !== 'ACTIVE') {
            Api::fail('qr_invalid');
        }
        // Un QR dynamique expire en 30 secondes : l'imprimer ne servirait à rien.
        if ($s->mode !== 'STATIC') {
            Api::fail('conflict', 409);
        }

        return response($posters->pdf($s), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="affiche-flow-connect.pdf"',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function image(Request $r, string $id)
    {
        $s = Store::get($r, 'qr_stations', $id);
        if ($s->status !== 'ACTIVE') {
            Api::fail('qr_invalid');
        }

        return response($this->qr->png($s), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'no-store']);
    }
}
