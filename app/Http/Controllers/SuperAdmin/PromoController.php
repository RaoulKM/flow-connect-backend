<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Support\Api;
use App\Support\Store;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PromoController
{
    private const RULES = [
        'ends_at' => 'nullable|date|after_or_equal:today',
        'visible' => 'sometimes|boolean',
        'max_uses' => 'nullable|integer|min:1|max:1000000',
    ];

    public function index()
    {
        return Api::ok(Store::page(DB::table('promos')->select('promos.*')->selectSub(
            DB::table('payment_intents')->whereColumn('promo_id', 'promos.id')->where('status', 'PAID')->selectRaw('count(*)'), 'uses')));
    }

    public function create(Request $r)
    {
        $r->merge(['code' => is_string($r->input('code')) ? strtoupper(trim($r->input('code'))) : null]);
        $v = $r->validate([
            'code' => ['required', 'regex:/^[A-Z0-9_-]{3,30}$/', 'unique:promos,code'],
            'percent' => 'required|integer|between:1,100',
            'plan_id' => 'nullable|uuid|exists:plans,id',
            'period' => 'nullable|in:month,year',
        ] + self::RULES);
        $id = Store::add('promos', $this->lastDay($v));
        Store::audit($r, 'promo_created', 'promos', $id);

        return Api::ok(['id' => $id], 'created', 201);
    }

    /** Le code et la remise ne changent plus : des clients les connaissent déjà. */
    public function update(Request $r, string $id)
    {
        $v = $r->validate(['active' => 'sometimes|boolean'] + self::RULES);
        if (! DB::table('promos')->where('id', $id)->update($this->lastDay($v) + ['updated_at' => now()])) {
            Api::fail('not_found', 404);
        }
        Store::audit($r, 'promo_updated', 'promos', $id);

        return Api::ok();
    }

    /** Le jour de fin est inclus. */
    private function lastDay(array $v): array
    {
        return isset($v['ends_at']) ? ['ends_at' => CarbonImmutable::parse($v['ends_at'])->endOfDay()] + $v : $v;
    }
}
