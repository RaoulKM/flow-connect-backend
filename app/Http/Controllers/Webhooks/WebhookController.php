<?php

namespace App\Http\Controllers\Webhooks;

use App\Services\Company\BillingService;
use App\Support\Api;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WebhookController
{
    private function verify(Request $r): void
    {
        $key = config('flow.webhook_secret');
        $t = $r->header('X-Flow-Timestamp', '');
        $sig = $r->header('X-Flow-Signature', '');
        if (! is_string($key) || strlen($key) < 32 || ! ctype_digit($t) || abs(time() - (int) $t) > 300 || ! hash_equals(hash_hmac('sha256', $t.'.'.$r->getContent(), $key), $sig)) {
            Api::fail('unauthenticated', 401);
        }
    }

    private function receipt(string $provider, string $event): bool
    {
        return DB::table('webhook_receipts')->insertOrIgnore([
            'id' => (string) Str::uuid(),
            'provider' => $provider,
            'event_id' => $event,
            'created_at' => now(),
            'updated_at' => now(),
        ]) === 1;
    }

    public function payment(Request $r, BillingService $b)
    {
        $this->verify($r);
        $v = $r->validate([
            'event_id' => 'required|string|max:190',
            'reference' => 'required|uuid',
            'provider_ref' => 'required|string|max:190',
            'status' => 'required|in:PAID,FAILED',
            'amount' => 'required|integer|min:0',
            'currency' => 'required|string|size:3',
        ]);

        return DB::transaction(function () use ($v, $b) {
            if (! $this->receipt('payment', $v['event_id'])) {
                return Api::ok(['duplicate' => true]);
            }$p = DB::table('payment_intents')->where('id', $v['reference'])->lockForUpdate()->first() ?? Api::fail('not_found', 404);
            if ($p->amount != $v['amount'] || $p->currency !== $v['currency'] || $p->provider_ref !== $v['provider_ref']) {
                Api::fail('conflict', 409);
            }if ($p->status === 'PAID') {
                return Api::ok(['duplicate' => true]);
            }if ($v['status'] === 'PAID') {
                $b->settle($p);
            }DB::table('payment_intents')->where('id', $p->id)->update(['status' => $v['status']]);

            return Api::ok();
        });
    }

    public function delivery(Request $r)
    {
        $this->verify($r);
        $v = $r->validate([
            'event_id' => 'required|string|max:190',
            'reference' => 'required|uuid',
            'provider_ref' => 'required|string|max:190',
            'status' => 'required|in:DELIVERED,FAILED',
        ]);

        return DB::transaction(function () use ($v) {
            if (! $this->receipt('delivery', $v['event_id'])) {
                return Api::ok(['duplicate' => true]);
            }$inv = DB::table('invitations')->where('id', $v['reference'])->where('provider_ref', $v['provider_ref'])->first() ?? Api::fail('not_found', 404);
            if ($inv->status !== 'DELIVERED') {
                DB::table('invitations')->where('id', $inv->id)->update([
                    'status' => $v['status'],
                    'delivered_at' => $v['status'] === 'DELIVERED' ? now() : null,
                ]);
            }

            return Api::ok();
        });
    }
}
