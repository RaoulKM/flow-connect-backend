<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Support\Api;
use App\Support\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PlatformController
{
    public function roadmap()
    {
        return Api::ok(Store::page(DB::table('roadmap_items')));
    }

    public function roadmapCreate(Request $r)
    {
        $v = $r->validate([
            'title' => 'required|string|max:150',
            'description' => 'required|string|max:2000',
            'status' => 'required|in:PLANNED,IN_PROGRESS,RELEASED',
            'priority' => 'required|in:LOW,MEDIUM,HIGH',
            'target_date' => 'nullable|date_format:Y-m-d',
        ]);
        $id = Store::add('roadmap_items', $v);

        return Api::ok(['id' => $id], 'created', 201);
    }

    public function roadmapUpdate(Request $r, string $id)
    {
        $v = $r->validate([
            'title' => 'sometimes|string|max:150',
            'description' => 'sometimes|string|max:2000',
            'status' => 'sometimes|in:PLANNED,IN_PROGRESS,RELEASED',
            'priority' => 'sometimes|in:LOW,MEDIUM,HIGH',
            'target_date' => 'nullable|date_format:Y-m-d',
        ]);
        if (! DB::table('roadmap_items')->where('id', $id)->exists()) {
            Api::fail('not_found', 404);
        }DB::table('roadmap_items')->where('id', $id)->update($v + ['updated_at' => now()]);

        return Api::ok();
    }

    public function settings()
    {
        return Api::ok(DB::table('platform_settings')->get()->mapWithKeys(fn ($row) => [$row->key => json_decode($row->value, true)]));
    }

    public function setting(Request $r)
    {
        $v = $r->validate([
            'key' => 'required|in:platform_name,support_email,default_locale,currency,registration_open,maintenance_message',
            'value' => 'present',
        ]);
        $rules = match ($v['key']) {
            'support_email' => 'email','default_locale' => 'in:fr,en','currency' => 'string|size:3','registration_open' => 'boolean',default => 'string|max:500'
        };
        validator(['value' => $v['value']], ['value' => $rules])->validate();
        DB::table('platform_settings')->updateOrInsert(['key' => $v['key']], [
            'id' => (string) Str::uuid(),
            'value' => json_encode($v['value']),
            'updated_at' => now(),
            'created_at' => now(),
        ]);
        Store::audit($r, 'setting_updated', 'platform_settings');

        return Api::ok();
    }

    public function planUpdate(Request $r, string $id)
    {
        $v = $r->validate([
            'name' => 'sometimes|string|max:100',
            'price_minor' => 'sometimes|integer|min:0',
            'price_year_minor' => 'sometimes|nullable|integer|min:1',
            'currency' => 'sometimes|string|size:3',
            'max_members' => 'sometimes|integer|min:1',
            'max_sites' => 'sometimes|integer|min:1',
            'dynamic' => 'sometimes|boolean',
            'active' => 'sometimes|boolean',
            'features' => 'sometimes|array:exports,imports',
            'features.*' => 'boolean',
        ]);
        DB::transaction(function () use ($r, $id, $v) {
            $p = DB::table('plans')->where('id', $id)->lockForUpdate()->first() ?? Api::fail('not_found', 404);
            $new = $v + (array) $p;
            if ($new['price_year_minor'] > 12 * $new['price_minor']) {
                Api::fail('year_price', 422);
            }
            DB::table('plan_versions')->insertOrIgnore([
                'id' => (string) Str::uuid(),
                'plan_id' => $id,
                'version' => $p->version,
                'snapshot' => json_encode($p),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            if (isset($v['features'])) {
                $v['features'] = json_encode($v['features']);
            }DB::table('plans')->where('id', $id)->update($v + ['version' => $p->version + 1, 'updated_at' => now()]);
            Store::audit($r, 'plan_updated', 'plans', $id);
        });

        return Api::ok(DB::table('plans')->find($id));
    }

    public function planVersions(Request $r, string $id)
    {
        return Api::ok(Store::page(DB::table('plan_versions')->where('plan_id', $id)));
    }
}
