<?php

namespace App\Http\Controllers\HR;

use App\Services\HR\ScheduleService;
use App\Support\Api;
use App\Support\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ScheduleController
{
    public function __construct(private ScheduleService $s) {}

    public function templates(Request $r)
    {
        return Api::ok(Store::page(Store::scoped($r, 'schedule_templates')));
    }

    public function template(Request $r)
    {
        $v = $r->validate([
            'name' => 'required|string|max:100',
            'timezone' => 'required|timezone',
            'grace_minutes' => 'required|integer|min:0|max:120',
            'slots' => 'required|array|min:1|max:28',
            'slots.*.weekday' => 'required|integer|min:1|max:7',
            'slots.*.start' => 'required|date_format:H:i',
            'slots.*.end' => 'required|date_format:H:i',
            'slots.*.break_minutes' => 'required|integer|min:0|max:720',
        ]);
        foreach ($v['slots'] as $slot) {
            if ($slot['start'] === $slot['end'] || $slot['break_minutes'] >= $this->s->minutes($slot['start'], $slot['end'])) {
                Api::fail('schedule_conflict');
            }
        }
        $intervals = [];
        foreach ($v['slots'] as $slot) {
            [$h,$m] = explode(':', $slot['start']);
            $start = ((int) $slot['weekday'] - 1) * 1440 + $h * 60 + $m;
            $end = $start + $this->s->minutes($slot['start'], $slot['end']);
            foreach ($intervals as [$a,$b]) {
                foreach ([-10080, 0, 10080] as $shift) {
                    if ($start < $b + $shift && $end > $a + $shift) {
                        Api::fail('schedule_conflict');
                    }
                }
            }$intervals[] = [$start, $end];
        }
        $id = DB::transaction(function () use ($r, $v) {
            DB::table('organizations')->where('id', Store::org($r))->lockForUpdate()->first();
            $version = (Store::scoped($r, 'schedule_templates')->where('name', $v['name'])->max('version') ?? 0) + 1;

            return Store::add('schedule_templates', [
                'org_id' => Store::org($r),
                'name' => $v['name'],
                'version' => $version,
                'timezone' => $v['timezone'],
                'grace_minutes' => $v['grace_minutes'],
                'slots' => json_encode($v['slots']),
            ]);
        });

        return Api::ok(['id' => $id], 'created', 201);
    }

    public function assignments(Request $r)
    {
        return Api::ok(Store::page(Store::scoped($r, 'schedule_assignments')));
    }

    public function assign(Request $r)
    {
        $v = $r->validate([
            'template_id' => 'required|uuid',
            'scope' => 'required|in:ORG,CATEGORY,DEPARTMENT,MEMBER',
            'target' => 'nullable|string',
            'valid_from' => 'required|date_format:Y-m-d',
            'valid_to' => 'nullable|date_format:Y-m-d|after_or_equal:valid_from',
        ]);
        Store::get($r, 'schedule_templates', $v['template_id']);
        $target = $v['target'] ?? null;
        if ($v['scope'] === 'ORG' && $target !== null || $v['scope'] !== 'ORG' && ! $target) {
            Api::fail('validation');
        }
        if ($v['scope'] === 'CATEGORY' && ! in_array($target, ['STAFF', 'INTERN'])) {
            Api::fail('validation');
        }
        if (in_array($v['scope'], ['DEPARTMENT', 'MEMBER'])) {
            Store::get($r, $v['scope'] === 'MEMBER' ? 'accounts' : 'departments', $target);
        }
        $id = DB::transaction(function () use ($r, $v, $target) {
            DB::table('organizations')->where('id', Store::org($r))->lockForUpdate()->first();
            if (Store::scoped($r, 'schedule_assignments')->where('scope', $v['scope'])->where('target', $target)->where('valid_from', '<=', $v['valid_to'] ?? '9999-12-31')->where(fn ($q) => $q->whereNull('valid_to')->orWhere('valid_to', '>=', $v['valid_from']))->exists()) {
                Api::fail('schedule_conflict', 409);
            }

            return Store::add('schedule_assignments', ['org_id' => Store::org($r)] + $v);
        });

        return Api::ok(['id' => $id], 'created', 201);
    }

    public function endAssignment(Request $r, string $id)
    {
        $a = Store::get($r, 'schedule_assignments', $id);
        $v = $r->validate(['valid_to' => 'required|date_format:Y-m-d']);
        if ($v['valid_to'] < $a->valid_from || ($a->valid_to && $v['valid_to'] > $a->valid_to)) {
            Api::fail('schedule_conflict');
        }Store::scoped($r, 'schedule_assignments')->where('id', $id)->update($v);
        Store::audit($r, 'assignment_end', 'schedule_assignments', $id);

        return Api::ok();
    }

    public function overrides(Request $r)
    {
        return Api::ok(Store::page(Store::scoped($r, 'schedule_overrides')));
    }

    public function override(Request $r)
    {
        $v = $r->validate([
            'account_id' => 'required|uuid',
            'work_date' => 'required|date_format:Y-m-d',
            'type' => 'required|in:OFF,WORK',
            'start' => 'required_if:type,WORK|nullable|date_format:H:i',
            'end' => 'required_if:type,WORK|nullable|date_format:H:i',
            'break_minutes' => 'required|integer|min:0|max:720',
            'reason' => 'required|string|max:250',
        ]);
        Store::get($r, 'accounts', $v['account_id']);
        if ($v['type'] === 'WORK' && ($v['start'] === $v['end'] || $v['break_minutes'] >= $this->s->minutes($v['start'], $v['end']))) {
            Api::fail('schedule_conflict');
        }$id = Store::add('schedule_overrides', ['org_id' => Store::org($r)] + $v);

        return Api::ok(['id' => $id], 'created', 201);
    }
}
