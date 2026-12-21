<?php

namespace App\Services\HR;

use App\Support\Api;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PermissionService
{
    public const DEFAULT_HR = ['dashboard.read', 'profile.read', 'employees.read', 'employees.write', 'invitations.write', 'sites.read', 'sites.write', 'schedules.read', 'schedules.write', 'attendance.read', 'corrections.write', 'reports.read', 'exports.write', 'imports.write', 'support.write'];

    public function permissions(object $actor): array
    {
        if ($actor->role === 'COMPANY_ADMIN') {
            return ['*'];
        }
        if ($actor->role !== 'HR') {
            return [];
        }
        $row = DB::table('role_permissions')->where('org_id', $actor->org_id)->where('account_id', $actor->id)->first();

        return $row ? json_decode($row->permissions, true) : self::DEFAULT_HR;
    }

    public function check(Request $r, object $actor): void
    {
        if ($actor->role !== 'HR') {
            return;
        }
        $path = $r->path();
        if (! str_starts_with($path, 'api/v1/company/')) {
            return;
        }
        $suffix = substr($path, strlen('api/v1/company/'));
        $parts = explode('/', $suffix);
        $read = $r->isMethod('GET');
        $permission = match ($parts[0]) {
            'dashboard' => 'dashboard.read','profile' => 'profile.read','subscription' => 'profile.read',
            'employees' => str_contains($suffix, '/invitations') ? 'invitations.write' : ($read ? 'employees.read' : 'employees.write'),
            'invitations' => 'invitations.write','sites','departments' => $read ? 'sites.read' : 'sites.write',
            'schedule' => $read ? 'schedules.read' : 'schedules.write','reports' => 'reports.read','attendance' => 'attendance.read',
            'corrections' => $read ? 'attendance.read' : 'corrections.write','exports','export-jobs' => 'exports.write','imports' => 'imports.write',
            'support' => 'support.write',default => '__denied__'
        };
        if (! in_array($permission, $this->permissions($actor), true)) {
            Api::fail('forbidden', 403);
        }
    }
}
