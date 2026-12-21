<?php

namespace App\Http\Controllers\Company;

use App\Services\Company\BillingService;
use App\Support\Api;
use App\Support\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BillingController
{
    public function checkout(Request $r, BillingService $b)
    {
        $v = $r->validate(['plan_id' => 'required|uuid', 'promo' => 'nullable|string|max:40', 'period' => 'in:month,year']);
        $p = DB::table('plans')->where('active', true)->find($v['plan_id']) ?? Api::fail('not_found', 404);

        return Api::ok($b->checkout(Store::org($r), $p, $v['promo'] ?? null, $v['period'] ?? 'month'), 'created', 201);
    }

    public function promo(Request $r, BillingService $b)
    {
        $v = $r->validate(['plan_id' => 'required|uuid', 'code' => 'required|string|max:40', 'period' => 'in:month,year']);
        $p = $b->promo(Store::org($r), $v['code'], $v['plan_id'], $v['period'] ?? 'month');

        return Api::ok(['code' => $p->code, 'percent' => $p->percent]);
    }

    public function payments(Request $r)
    {
        return Api::ok(Store::page(Store::scoped($r, 'payment_intents')->select('id', 'plan_id', 'period', 'status', 'amount', 'currency', 'checkout_url', 'created_at')));
    }
}
