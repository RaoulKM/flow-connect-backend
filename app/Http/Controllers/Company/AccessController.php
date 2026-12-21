<?php

namespace App\Http\Controllers\Company;

use App\Services\HR\PermissionService;
use App\Support\Api;
use App\Support\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class AccessController
{
    public function roles(Request $r)
    {
        return Api::ok([
            'available' => PermissionService::DEFAULT_HR,
            'hr' => Store::scoped($r, 'accounts')->where('role', 'HR')->select('id', 'name', 'email', 'status', 'created_at')->get(),
            'assignments' => Store::scoped($r, 'role_permissions')->get(),
        ]);
    }

    public function permissions(Request $r, string $id)
    {
        $a = Store::get($r, 'accounts', $id);
        if ($a->role !== 'HR') {
            Api::fail('not_found', 404);
        }$v = $r->validate([
            'permissions' => 'present|array',
            'permissions.*' => 'distinct|in:'.implode(',', PermissionService::DEFAULT_HR),
        ]);
        $old = Store::scoped($r, 'role_permissions')->where('account_id', $id)->first();
        if ($old) {
            DB::table('role_permissions')->where('id', $old->id)->update(['permissions' => json_encode($v['permissions'])]);
        } else {
            Store::add('role_permissions', [
                'org_id' => Store::org($r),
                'account_id' => $id,
                'permissions' => json_encode($v['permissions']),
            ]);
        }Store::audit($r, 'permissions_updated', 'accounts', $id);

        return Api::ok();
    }

    public function revokeCode(Request $r, string $id)
    {
        $v = $r->validate(['reason' => 'required|string|max:250']);
        $a = Store::get($r, 'accounts', $id);
        if ($a->role !== 'EMPLOYEE' || $a->status === 'ARCHIVED') {
            Api::fail('not_found', 404);
        }DB::transaction(function () use ($r, $v, $id) {
            $c = Store::scoped($r, 'flow_credentials')->where('account_id', $id)->lockForUpdate()->first() ?? Api::fail('not_found', 404);
            $code = 'FC-'.strtoupper(Store::secret());
            Store::add('credential_history', [
                'org_id' => Store::org($r),
                'account_id' => $id,
                'version' => $c->version,
                'reason' => $v['reason'],
            ]);
            DB::table('flow_credentials')->where('id', $c->id)->update([
                'digest' => Store::digest($code),
                'ciphertext' => Crypt::encryptString($code),
                'version' => $c->version + 1,
            ]);
            Store::scoped($r, 'accounts')->where('id', $id)->update(['status' => 'CREATED']);
            DB::table('sessions')->where('account_id', $id)->update(['revoked_at' => now()]);
            Store::audit($r, 'code_rotated', 'accounts', $id);
        });

        return Api::ok(null, 'updated');
    }

    public function sites(Request $r, string $id)
    {
        $a = Store::get($r, 'accounts', $id);
        if ($a->role !== 'EMPLOYEE') {
            Api::fail('not_found', 404);
        }$v = $r->validate(['site_ids' => 'required|array|min:1', 'site_ids.*' => 'uuid|distinct']);
        DB::transaction(function () use ($r, $v, $id) {
            DB::table('accounts')->where('id', $id)->lockForUpdate()->first();
            foreach ($v['site_ids'] as $site) {
                Store::get($r, 'sites', $site);
            }Store::scoped($r, 'member_sites')->where('account_id', $id)->delete();
            foreach ($v['site_ids'] as $site) {
                Store::add('member_sites', ['org_id' => Store::org($r), 'account_id' => $id, 'site_id' => $site]);
            }Store::audit($r, 'sites_updated', 'accounts', $id);
        });

        return Api::ok();
    }
}
