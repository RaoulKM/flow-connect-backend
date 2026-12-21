<?php

namespace App\Http\Controllers\Employee;

use App\Services\Employee\ReminderService;
use App\Services\Employee\ScanService;
use App\Services\HR\ScheduleService;
use App\Support\Api;
use App\Support\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AttendanceController
{
    public function scan(Request $r, ScanService $scans)
    {
        $scan = $r->validate([
            'payload' => 'required|string|max:500',
            'kind' => 'sometimes|in:IN,OUT', // Absent : le système choisit.
            'idempotency_key' => 'required|uuid',
            'position' => 'nullable|array',
            'position.latitude' => 'required_with:position|numeric|between:-90,90',
            'position.longitude' => 'required_with:position|numeric|between:-180,180',
            'position.accuracy' => 'nullable|numeric|min:0',
        ]);

        return Api::ok($scans->record($r, $scan), 'scan');
    }

    /** Prochain pointage attendu et rappels à programmer sur le téléphone. */
    public function next(Request $r, ScanService $scans, ReminderService $reminders)
    {
        $account = Store::actor($r);
        $enabled = DB::table('organizations')->where('id', $account->org_id)->value('notifications_enabled');

        return Api::ok([
            'kind' => $scans->nextKind($account, $reminders->timezone($account) ?? 'UTC'),
            'position' => $scans->needsPosition($account),
            'reminders' => array_map(fn ($x) => [
                'ref' => $x['ref'],
                'at' => $x['at']->toIso8601ZuluString(),
                'message' => __('messages.'.$x['key'], $x['params']),
            ], $enabled ? $reminders->upcoming($account) : []),
        ]);
    }

    public function history(Request $r)
    {
        return Api::ok(Store::page($this->days($r)));
    }

    public function schedule(Request $r, ScheduleService $schedule)
    {
        $account = Store::actor($r);
        $timezone = DB::table('organizations')->where('id', $account->org_id)->value('timezone');
        $date = $r->validate(['date' => 'sometimes|date_format:Y-m-d'])['date'] ?? now($timezone)->toDateString();

        return Api::ok(['date' => $date, 'schedule' => $schedule->resolve($account, $date, $timezone)]);
    }

    public function statistics(Request $r)
    {
        return Api::ok([
            'days' => $this->days($r)->count(),
            'net_minutes' => $this->days($r)->sum('net_minutes'),
            'late_days' => $this->days($r)->whereColumn('late_minutes', '>', 'grace_minutes')->count(),
        ]);
    }

    public function correction(Request $r)
    {
        $v = $r->validate([
            'day_id' => 'required|uuid',
            'reason' => 'required|string|max:500',
            'first_in' => 'required|date',
            'last_out' => 'required|date|after:first_in',
        ]);
        $day = Store::get($r, 'attendance_days', $v['day_id']);
        if ($day->account_id !== Store::actor($r)->id) {
            Api::fail('not_found', 404);
        }
        $id = Store::add('corrections', [
            'org_id' => Store::org($r),
            'account_id' => $day->account_id,
            'day_id' => $day->id,
            'reason' => $v['reason'],
            'changes' => json_encode(['first_in' => $v['first_in'], 'last_out' => $v['last_out']]),
        ]);

        return Api::ok(['id' => $id], 'created', 201);
    }

    private function days(Request $r)
    {
        return Store::scoped($r, 'attendance_days')->where('account_id', Store::actor($r)->id);
    }
}
