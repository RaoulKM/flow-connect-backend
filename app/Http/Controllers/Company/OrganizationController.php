<?php

namespace App\Http\Controllers\Company;

use App\Services\Company\BillingService;
use App\Support\Api;
use App\Support\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class OrganizationController
{
    public function profile(Request $r)
    {
        $a = DB::table('organizations')->find(Store::org($r));

        return Api::ok($a);
    }

    public function update(Request $r)
    {
        $v = $r->validate([
            'name' => 'sometimes|string|max:150',
            'locale' => 'sometimes|in:fr,en',
            'timezone' => 'sometimes|timezone',
            'notifications_enabled' => 'sometimes|boolean',
            'retention_days' => 'sometimes|integer|min:30|max:3650',
        ]);
        DB::table('organizations')->where('id', Store::org($r))->update($v + ['updated_at' => now()]);

        return $this->profile($r);
    }

    public function showLogo(Request $r)
    {
        $disk = Storage::disk('local');
        $path = DB::table('organizations')->where('id', Store::org($r))->value('logo_path');
        if (! $path || ! $disk->exists($path)) {
            Api::fail('not_found', 404);
        }

        return $disk->response($path, null, ['Cache-Control' => 'private, no-store']);
    }

    public function logo(Request $r)
    {
        $r->validate(['logo' => 'required|image|mimes:png,jpg,jpeg,webp|max:2048']);
        $path = $r->file('logo')->store('logos/'.Store::org($r), 'local');
        DB::table('organizations')->where('id', Store::org($r))->update(['logo_path' => $path]);

        return Api::ok(null, 'updated');
    }

    public function list(Request $r, string $resource)
    {
        return Api::ok(Store::page(Store::scoped($r, $this->table($resource))));
    }

    private const POSITION = [
        'latitude' => 'nullable|required_with:longitude|numeric|between:-90,90',
        'longitude' => 'nullable|required_with:latitude|numeric|between:-180,180',
        'radius_m' => 'sometimes|integer|between:50,5000',
    ];

    private function table(string $r): string
    {
        return match ($r) {
            'sites' => 'sites','departments' => 'departments',default => Api::fail('not_found', 404)
        };
    }

    public function create(Request $r, string $resource)
    {
        $table = $this->table($resource);
        $v = $r->validate(['name' => 'required|string|max:150'] + ($table === 'sites' ? [
            'address' => 'nullable|string|max:250',
            'timezone' => 'required|timezone',
        ] + self::POSITION : []));
        $id = DB::transaction(function () use ($r, $table, $v) {
            DB::table('organizations')->where('id', Store::org($r))->lockForUpdate()->first();
            if ($table === 'sites') {
                app(BillingService::class)->limit(Store::org($r), 'sites');
            }

            return Store::add($table, ['org_id' => Store::org($r)] + $v);
        });
        Store::audit($r, 'created', $table, $id);

        return Api::ok(Store::get($r, $table, $id), 'created', 201);
    }

    public function edit(Request $r, string $resource, string $id)
    {
        $table = $this->table($resource);
        $row = Store::get($r, $table, $id);
        $v = $r->validate([
            'name' => 'sometimes|string|max:150',
            'status' => 'sometimes|in:ACTIVE,ARCHIVED',
        ] + ($table === 'sites' ? ['address' => 'nullable|string|max:250', 'timezone' => 'sometimes|timezone'] + self::POSITION : []));
        if ($table === 'sites' && $row->status === 'ARCHIVED' && ($v['status'] ?? null) === 'ACTIVE') {
            app(BillingService::class)->limit(Store::org($r), 'sites');
        }
        Store::scoped($r, $table)->where('id', $id)->update($v + ['updated_at' => now()]);

        return Api::ok(Store::get($r, $table, $id), 'updated');
    }

    public function dashboard(Request $r)
    {
        $date = now(DB::table('organizations')->where('id', Store::org($r))->value('timezone'))->toDateString();
        $q = Store::scoped($r, 'attendance_days')->where('work_date', $date);

        return Api::ok([
            'date' => $date,
            'employees' => Store::scoped($r, 'accounts')->where('role', 'EMPLOYEE')->where('status', 'ACTIVE')->count(),
            'present' => (clone $q)->whereNotNull('first_in')->count(),
            'late' => (clone $q)->whereColumn('late_minutes', '>', 'grace_minutes')->count(),
            'completed' => (clone $q)->whereNotNull('last_out')->count(),
            'absent' => (clone $q)->where('status', 'ABSENT')->count(),
            'incomplete' => (clone $q)->where('status', 'INCOMPLETE')->count(),
        ]);
    }

    public function subscription(Request $r, BillingService $billing)
    {
        $s = $billing->status(Store::org($r));

        return Api::ok([
            'state' => $s->state,
            'plan_id' => $s->sub?->plan_id,
            'plan_snapshot' => $s->plan,
            'start_at' => $s->start->toDateTimeString(),
            'end_at' => $s->end?->toDateTimeString(),
            'blocked_at' => $s->blocked?->toDateTimeString(),
            'credit' => $billing->credit($s),
            'next' => $s->next ? [
                'plan_id' => $s->next->plan_id,
                'name' => json_decode($s->next->plan_snapshot, true)['name'],
                'start_at' => $s->next->start_at,
                'end_at' => $s->next->end_at,
            ] : null,
            'usage' => $billing->usage(Store::org($r)),
            'used_promos' => $billing->usedPromos(Store::org($r)),
        ]);
    }

    public function hr(Request $r)
    {
        $v = $r->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email',
            'password' => 'required|string|min:12|max:128',
        ]);
        $id = Store::add('accounts', [
            'org_id' => Store::org($r),
            'role' => 'HR',
            'status' => 'ACTIVE',
            'name' => $v['name'],
            'email' => strtolower($v['email']),
            'password' => Hash::make($v['password']),
        ]);

        return Api::ok(['id' => $id], 'created', 201);
    }
}
