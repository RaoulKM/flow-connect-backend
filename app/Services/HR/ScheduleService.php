<?php

namespace App\Services\HR;

use Carbon\CarbonImmutable as C;
use Illuminate\Support\Facades\DB;

class ScheduleService
{
    public function resolve(object $a, string $date, string $tz): ?array
    {
        $o = DB::table('schedule_overrides')->where('org_id', $a->org_id)->where('account_id', $a->id)->where('work_date', $date)->first();
        if ($o) {
            if ($o->type === 'OFF') {
                return null;
            }

            return $this->window($date, $tz, $o->start, $o->end, $o->break_minutes, 0, null);
        }
        $assign = DB::table('schedule_assignments')->where('org_id', $a->org_id)->where('valid_from', '<=', $date)->where(fn ($q) => $q->whereNull('valid_to')->orWhere('valid_to', '>=', $date))->get()->filter(fn ($x) => match ($x->scope) {
            'MEMBER' => $x->target === $a->id,'DEPARTMENT' => $x->target === $a->department_id,'CATEGORY' => $x->target === $a->category,'ORG' => true,default => false
        })->sortByDesc(fn ($x) => array_search($x->scope, ['ORG', 'CATEGORY', 'DEPARTMENT', 'MEMBER']));
        $hit = $assign->first();
        if (! $hit) {
            return null;
        }
        $t = DB::table('schedule_templates')->where('org_id', $a->org_id)->find($hit->template_id);
        $weekday = C::parse($date, $t->timezone)->dayOfWeekIso;
        $windows = [];
        foreach (json_decode($t->slots, true) as $slot) {
            if ((int) $slot['weekday'] === $weekday) {
                $windows[] = $this->window($date, $t->timezone, $slot['start'], $slot['end'], $slot['break_minutes'], $t->grace_minutes, $t->id);
            }
        }
        if (! $windows) {
            return null;
        }usort($windows, fn ($a, $b) => strcmp($a['expected_start'], $b['expected_start']));
        $first = $windows[0];
        $last = end($windows);
        $first['expected_end'] = $last['expected_end'];
        $first['break_minutes'] = array_sum(array_column($windows, 'break_minutes'));
        $first['planned_windows'] = json_encode($windows);

        return $first;
    }

    private function window($date, $tz, $start, $end, $break, $grace, $template): array
    {
        $s = C::parse("$date $start", $tz);
        $e = C::parse("$date $end", $tz);
        if ($e->lte($s)) {
            $e = $e->addDay();
        }

        return [
            'template_id' => $template,
            'expected_start' => $s->utc()->format('Y-m-d H:i:s'),
            'expected_end' => $e->utc()->format('Y-m-d H:i:s'),
            'break_minutes' => $break,
            'grace_minutes' => $grace,
        ];
    }

    public function minutes(string $start, string $end): int
    {
        [$sh,$sm] = explode(':', $start);
        [$eh,$em] = explode(':', $end);
        $d = ($eh * 60 + $em) - ($sh * 60 + $sm);

        return $d <= 0 ? $d + 1440 : $d;
    }
}
