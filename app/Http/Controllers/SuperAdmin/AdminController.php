<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Support\Api;
use App\Support\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminController
{
    public function overview()
    {
        return Api::ok([
            'organizations' => DB::table('organizations')->count(),
            'active_organizations' => DB::table('organizations')->where('status', 'ACTIVE')->count(),
            'employees' => DB::table('accounts')->where('role', 'EMPLOYEE')->count(),
            'active_subscriptions' => DB::table('subscriptions')->where('status', 'ACTIVE')->where('start_at', '<=', now())->where(fn ($q) => $q->whereNull('end_at')->orWhere('end_at', '>', now()))->distinct()->count('org_id'),
            'scans' => DB::table('attendance_events')->count(),
        ]);
    }

    public function organizations()
    {
        return Api::ok(Store::page(DB::table('organizations')->select('id', 'code', 'name', 'status', 'created_at')));
    }

    public function status(Request $r, string $id)
    {
        $v = $r->validate(['status' => 'required|in:ACTIVE,SUSPENDED']);
        if (! DB::table('organizations')->where('id', $id)->update($v)) {
            Api::fail('not_found', 404);
        }Store::audit($r, 'organization_status', 'organizations', $id);

        return Api::ok();
    }

    public function users()
    {
        return Api::ok(Store::page(DB::table('accounts')->select('id', 'org_id', 'role', 'status', 'created_at')));
    }

    public function plans()
    {
        return Api::ok(Store::page(DB::table('plans')));
    }

    public function plan(Request $r)
    {
        $v = $r->validate([
            'code' => 'required|string|max:40',
            'name' => 'required|string|max:100',
            'price_minor' => 'required|integer|min:0',
            'price_year_minor' => 'nullable|integer|min:1',
            'currency' => 'required|string|size:3',
            'max_members' => 'required|integer|min:1',
            'max_sites' => 'required|integer|min:1',
            'dynamic' => 'required|boolean',
        ]);
        if (($v['price_year_minor'] ?? 0) > 12 * $v['price_minor']) {
            Api::fail('year_price', 422);
        }
        $id = Store::add('plans', $v);

        return Api::ok(['id' => $id], 'created', 201);
    }

    public function subscription(Request $r)
    {
        $v = $r->validate([
            'org_id' => 'required|uuid|exists:organizations,id',
            'plan_id' => 'required|uuid|exists:plans,id',
            'end_at' => 'nullable|date|after:now',
        ]);
        $id = DB::transaction(function () use ($v) {
            DB::table('organizations')->where('id', $v['org_id'])->lockForUpdate()->first();
            $plan = DB::table('plans')->find($v['plan_id']);
            if (! $plan->active) {
                Api::fail('conflict', 409);
            }DB::table('subscriptions')->where('org_id', $v['org_id'])->where('status', 'ACTIVE')->update([
                'status' => 'ENDED',
                'end_at' => now(),
            ]);

            return Store::add('subscriptions', [
                'status' => 'ACTIVE',
                'start_at' => now(),
                'plan_snapshot' => json_encode($plan),
            ] + $v);
        });

        return Api::ok(['id' => $id], 'created', 201);
    }

    public function subscriptions()
    {
        return Api::ok(Store::page(DB::table('subscriptions')));
    }

    public function audit()
    {
        return Api::ok(Store::page(DB::table('audit_logs')));
    }

    public function intelligence(Request $r)
    {
        $v = $r->validate(['days' => 'sometimes|integer|min:1|max:365']);
        $days = $v['days'] ?? 30;
        $q = DB::table('product_events')->where('created_at', '>=', now()->subDays($days));
        $total = DB::table('organizations')->count();
        $active = (clone $q)->whereNotNull('org_id')->distinct()->count('org_id');

        return Api::ok([
            'period_days' => $days,
            'active_organizations' => $active,
            'organizations_total' => $total,
            'active_employees' => (clone $q)->whereNotNull('subject_hash')->distinct()->count('subject_hash'),
            'events' => (clone $q)->selectRaw('event_name, count(*) as total')->groupBy('event_name')->get(),
            'funnel' => [
                'created' => (clone $q)->where('event_name', 'org_created')->distinct()->count('org_id'),
                'employees' => (clone $q)->where('event_name', 'employee_created')->distinct()->count('org_id'),
                'qr' => (clone $q)->where('event_name', 'qr_configured')->distinct()->count('org_id'),
                'scan' => (clone $q)->where('event_name', 'scan_accepted')->distinct()->count('org_id'),
            ],
            'dynamic_sites' => DB::table('qr_stations')->where('mode', 'DYNAMIC')->where('status', 'ACTIVE')->count(),
        ]);
    }

    public function tickets()
    {
        return Api::ok(Store::withAuthors(Store::page(DB::table('support_tickets'))));
    }

    public function ticketStatus(Request $r, string $id)
    {
        $v = $r->validate(['status' => 'required|in:OPEN,IN_PROGRESS,CLOSED']);
        if (! DB::table('support_tickets')->where('id', $id)->update($v)) {
            Api::fail('not_found', 404);
        }

        return Api::ok();
    }
}
