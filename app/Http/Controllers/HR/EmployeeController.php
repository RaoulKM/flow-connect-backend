<?php

namespace App\Http\Controllers\HR;

use App\Services\Auth\AuthService;
use App\Services\Company\BillingService;
use App\Support\Api;
use App\Support\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class EmployeeController
{
    public function __construct(private AuthService $auth) {}

    public function index(Request $r)
    {
        return Api::ok(Store::page(Store::scoped($r, 'accounts')->where('role', 'EMPLOYEE')->select('id', 'name', 'email', 'phone', 'employee_no', 'category', 'status', 'department_id', 'created_at')));
    }

    public function create(Request $r)
    {
        $v = $r->validate([
            'name' => 'required|string|max:150',
            'email' => 'nullable|email',
            'phone' => 'nullable|string|max:30',
            'category' => 'required|in:STAFF,INTERN',
            'department_id' => 'nullable|uuid',
            'site_ids' => 'required|array|min:1',
            'site_ids.*' => 'uuid|distinct',
        ]);

        return Api::ok($this->createMember($r, $v), 'created', 201);
    }

    public function createMember(Request $r, array $v): array
    {
        return DB::transaction(function () use ($r, $v) {
            $org = Store::org($r);
            DB::table('organizations')->where('id', $org)->lockForUpdate()->first();
            if (! empty($v['department_id'])) {
                Store::get($r, 'departments', $v['department_id']);
            }
            foreach ($v['site_ids'] as $site) {
                Store::get($r, 'sites', $site);
            }
            app(BillingService::class)->limit($org, 'members');
            $id = Store::add('accounts', [
                'identity_id' => Store::identity($v['email'] ?? null),
                'org_id' => $org,
                'role' => 'EMPLOYEE',
                'name' => $v['name'],
                'email' => isset($v['email']) ? strtolower($v['email']) : null,
                'phone' => $v['phone'] ?? null,
                'category' => $v['category'],
                'employee_no' => 'EMP-'.strtoupper(bin2hex(random_bytes(6))),
                'department_id' => $v['department_id'] ?? null,
                'status' => 'CREATED',
            ]);
            $this->auth->code($id, $org);
            foreach ($v['site_ids'] as $site) {
                Store::add('member_sites', ['org_id' => $org, 'account_id' => $id, 'site_id' => $site]);
            }
            Store::audit($r, 'employee_created', 'accounts', $id);
            Store::event($org, 'employee_created', $id);

            return $this->auth->profile(Store::get($r, 'accounts', $id));
        });
    }

    public function show(Request $r, string $id)
    {
        return Api::ok($this->auth->profile($this->employee($r, $id)));
    }

    private function employee(Request $r, string $id): object
    {
        $a = Store::get($r, 'accounts', $id);
        if ($a->role !== 'EMPLOYEE') {
            Api::fail('not_found', 404);
        }

        return $a;
    }

    public function update(Request $r, string $id)
    {
        $this->employee($r, $id);
        $v = $r->validate([
            'name' => 'sometimes|string|max:150',
            'category' => 'sometimes|in:STAFF,INTERN',
            'email' => 'sometimes|nullable|email',
            'phone' => 'sometimes|nullable|string|max:30',
            'department_id' => 'sometimes|nullable|uuid',
        ]);
        if (! empty($v['department_id'])) {
            Store::get($r, 'departments', $v['department_id']);
        }if (array_key_exists('email', $v)) {
            $v['identity_id'] = Store::identity($v['email']);
            $v['email'] = $v['email'] ? strtolower($v['email']) : null;
        }Store::scoped($r, 'accounts')->where('id', $id)->update($v + ['updated_at' => now()]);
        Store::audit($r, 'employee_updated', 'accounts', $id);

        return $this->show($r, $id);
    }

    public function suspend(Request $r, string $id)
    {
        $this->employee($r, $id);
        DB::transaction(function () use ($r, $id) {
            Store::scoped($r, 'accounts')->where('id', $id)->update(['status' => 'SUSPENDED']);
            DB::table('sessions')->where('account_id', $id)->update(['revoked_at' => now()]);
            Store::audit($r, 'suspend', 'accounts', $id);
        });

        return Api::ok();
    }

    public function reactivate(Request $r, string $id)
    {
        $a = $this->employee($r, $id);
        if ($a->status !== 'SUSPENDED') {
            Api::fail('conflict', 409);
        }Store::scoped($r, 'accounts')->where('id', $id)->update(['status' => 'INVITED']);

        return Api::ok();
    }

    public function invite(Request $r, string $id)
    {
        $a = $this->employee($r, $id);
        if (! in_array($a->status, ['CREATED', 'INVITED', 'ACTIVE'], true)) {
            Api::fail('conflict', 409);
        }
        $v = $r->validate(['channel' => 'required|in:EMAIL,SMS,WHATSAPP,MANUAL']);
        $channel = $v['channel'];
        if (($channel === 'EMAIL' && ! $a->email) || (in_array($channel, ['SMS', 'WHATSAPP']) && ! $a->phone)) {
            Api::fail('validation');
        }
        $result = DB::transaction(function () use ($r, $a, $id, $channel) {
            $inv = Store::add('invitations', [
                'org_id' => Store::org($r),
                'account_id' => $id,
                'channel' => $channel,
                'status' => $channel === 'MANUAL' ? 'MANUAL' : 'QUEUED',
                'attempts' => 0,
            ]);
            if ($channel === 'MANUAL') {
                Store::scoped($r, 'accounts')->where('id', $id)->where('status', 'CREATED')->update(['status' => 'INVITED']);
                $code = Crypt::decryptString(Store::scoped($r, 'flow_credentials')->where('account_id', $id)->value('ciphertext'));
            } else {
                Store::add('outbox_jobs', [
                    'org_id' => Store::org($r),
                    'invitation_id' => $inv,
                    'available_at' => now(),
                    'status' => 'PENDING',
                ]);
            }
            Store::audit($r, 'invitation', 'invitations', $inv);
            Store::event($a->org_id, 'invite_requested', $id);

            return [
                'id' => $inv,
                'channel' => $channel,
                'status' => $channel === 'MANUAL' ? 'MANUAL' : 'QUEUED',
            ] + ($channel === 'MANUAL' ? ['code' => $code] : []);
        });

        return Api::ok($result, 'invite', 201)->header('Cache-Control', 'no-store');
    }

    public function invitations(Request $r)
    {
        return Api::ok(Store::page(Store::scoped($r, 'invitations')));
    }

    public function resend(Request $r, string $id)
    {
        $inv = Store::get($r, 'invitations', $id);
        $r->merge(['channel' => $inv->channel]);

        return $this->invite($r, $inv->account_id);
    }
}
