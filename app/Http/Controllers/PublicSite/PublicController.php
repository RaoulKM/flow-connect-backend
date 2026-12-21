<?php

namespace App\Http\Controllers\PublicSite;

use App\Services\Company\BillingService;
use App\Support\Api;
use App\Support\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PublicController
{
    public function plans(BillingService $billing)
    {
        $promos = $billing->visiblePromos();

        return Api::ok(DB::table('plans')->where('active', true)->get()->each(function ($p) use ($promos) {
            $best = fn (string $period) => $p->price_minor > 0
                ? $promos->first(fn ($x) => (! $x->plan_id || $x->plan_id === $p->id) && (! $x->period || $x->period === $period)) : null;
            $p->promos = ['month' => $best('month'), 'year' => $best('year')];
        }));
    }

    public function contact(Request $r)
    {
        $v = $r->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email',
            'message' => 'required|string|max:2000',
        ]);
        Store::add('contact_requests', $v);

        return Api::ok(null, 'created', 201);
    }

    public function ticket(Request $r)
    {
        $v = $r->validate(['subject' => 'required|string|max:150', 'message' => 'required|string|max:2000']);
        $id = Store::add('support_tickets', ['org_id' => Store::org($r), 'account_id' => Store::actor($r)->id] + $v);

        return Api::ok(['id' => $id], 'created', 201);
    }
}
