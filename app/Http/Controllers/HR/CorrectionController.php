<?php

namespace App\Http\Controllers\HR;

use App\Support\Api;
use App\Support\Store;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CorrectionController
{
    public function index(Request $r)
    {
        return Api::ok(Store::page(Store::scoped($r, 'corrections')));
    }

    public function decide(Request $r, string $id)
    {
        $v = $r->validate(['status' => 'required|in:APPROVED,REJECTED', 'reason' => 'required|string|max:500']);
        DB::transaction(function () use ($r, $v, $id) {
            $correction = Store::scoped($r, 'corrections')->where('id', $id)->lockForUpdate()->first()
                ?? Api::fail('not_found', 404);
            if ($correction->status !== 'PENDING') {
                Api::fail('conflict', 409);
            }
            $day = Store::get($r, 'attendance_days', $correction->day_id);
            $approved = $v['status'] === 'APPROVED';
            if ($approved) {
                $this->apply($r, $day, $correction);
            }
            Store::scoped($r, 'corrections')->where('id', $id)->update([
                'status' => $v['status'],
                'decision_reason' => $v['reason'],
                'reviewer_id' => Store::actor($r)->id,
            ]);
            Store::notify(Store::org($r), $correction->account_id, $approved ? 'correction_approved' : 'correction_rejected');
            Store::audit($r, 'correction_decision', 'corrections', $id);
        });

        return Api::ok();
    }

    /** Corrige la journée et garde son état avant et après. */
    private function apply(Request $r, object $day, object $correction): void
    {
        $changes = json_decode($correction->changes, true);
        $in = CarbonImmutable::parse($changes['first_in'])->utc();
        $out = CarbonImmutable::parse($changes['last_out'])->utc();
        $late = $day->expected_start
            ? max(0, (int) CarbonImmutable::parse($day->expected_start, 'UTC')->diffInMinutes($in, false))
            : 0;
        $patch = [
            'first_in' => $in->format('Y-m-d H:i:s'),
            'last_out' => $out->format('Y-m-d H:i:s'),
            'net_minutes' => max(0, (int) $in->diffInMinutes($out) - $day->break_minutes),
            'late_minutes' => $late,
            'status' => 'CORRECTED',
        ];
        Store::add('attendance_adjustments', [
            'org_id' => Store::org($r),
            'day_id' => $day->id,
            'correction_id' => $correction->id,
            'actor_id' => Store::actor($r)->id,
            'before' => json_encode($day),
            'after' => json_encode($patch),
        ]);
        Store::scoped($r, 'attendance_days')->where('id', $day->id)->update($patch);
    }
}
