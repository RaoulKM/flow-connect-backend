<?php

namespace App\Services\Employee;

use App\Services\HR\ScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Règles des rappels de pointage : la commande flow:reminders et le téléphone suivent la même liste. */
class ReminderService
{
    private const BEFORE = 5;

    /** Minutes après la fin prévue, tant que le départ manque. */
    private const OVERDUE = [5, 15, 30, 60];

    /** Retard toléré du planificateur avant d'abandonner un rappel périmé. */
    private const CATCH_UP = 4;

    public function __construct(private ScheduleService $schedule) {}

    /** Rappel à envoyer maintenant, le plus récent seulement. */
    public function due(object $account): ?array
    {
        $now = CarbonImmutable::now('UTC');
        $list = array_filter(
            $this->between($account, $now->addMinutes(self::BEFORE)),
            fn ($x) => $x['at']->lte($now) && $x['at']->gt($now->subMinutes(self::CATCH_UP)),
        );

        return end($list) ?: null;
    }

    /** Rappels à programmer sur le téléphone. iOS en garde 64 au plus. */
    public function upcoming(object $account, int $days = 7): array
    {
        $now = CarbonImmutable::now('UTC');
        $list = array_filter($this->between($account, $now->addDays($days)), fn ($x) => $x['at']->gt($now));

        return array_slice(array_values($list), 0, 60);
    }

    /** Fuseau du premier site actif ; null si l'employé ne peut pointer nulle part. */
    public function timezone(object $account): ?string
    {
        return DB::table('member_sites')
            ->join('sites', 'sites.id', '=', 'member_sites.site_id')
            ->where('member_sites.org_id', $account->org_id)
            ->where('member_sites.account_id', $account->id)
            ->where('sites.status', 'ACTIVE')
            ->orderBy('sites.id')
            ->value('sites.timezone');
    }

    /** Rappels de la journée en cours (même commencée hier) jusqu'à $until. */
    private function between(object $account, CarbonImmutable $until): array
    {
        $tz = $this->timezone($account);
        if (! $tz) {
            return [];
        }
        $today = CarbonImmutable::now($tz)->startOfDay();
        $yesterday = $today->subDay()->toDateString();
        $days = DB::table('attendance_days')->where('account_id', $account->id)->where('work_date', '>=', $yesterday)->get()->keyBy(fn ($d) => substr($d->work_date, 0, 10));
        $list = [];
        for ($date = $today->subDay(); $date->lte($until->setTimezone($tz)); $date = $date->addDay()) {
            $day = $days->get($date->toDateString());
            // Hier ne compte que pour un pointage de nuit encore ouvert.
            if ($date->lt($today) && ! $this->isOpen($day)) {
                continue;
            }
            array_push($list, ...$this->forDate($account, $date->toDateString(), $tz, $day));
        }
        usort($list, fn ($a, $b) => $a['at'] <=> $b['at']);

        return $list;
    }

    private function isOpen(?object $day): bool
    {
        return $day && $day->first_in && ! $day->last_out;
    }

    private function forDate(object $account, string $date, string $tz, ?object $day): array
    {
        $plan = $this->schedule->resolve($account, $date, $tz);
        if (! $plan) {
            return [];
        }
        $windows = isset($plan['planned_windows']) ? json_decode($plan['planned_windows'], true) : [$plan];
        $arrivals = $day ? DB::table('attendance_events')->where('day_id', $day->id)->where('kind', 'IN')->orderBy('occurred_at')->pluck('occurred_at') : collect();
        // Une journée corrigée à la main peut n'avoir aucun événement.
        $count = max($arrivals->count(), $day?->first_in ? 1 : 0);
        $lastIn = CarbonImmutable::parse($arrivals->last() ?? $day?->first_in ?? $date, 'UTC');
        $list = [];
        foreach ($windows as $i => $w) {
            $start = CarbonImmutable::parse($w['expected_start'], 'UTC');
            $end = CarbonImmutable::parse($w['expected_end'], 'UTC');
            $clock = fn (CarbonImmutable $at) => $at->setTimezone($tz)->format('H:i');
            $add = function (string $key, CarbonImmutable $at, array $params) use (&$list, $date, $i) {
                $list[] = ['ref' => "$date:$i:$key:".$at->format('Hi'), 'key' => $key, 'at' => $at, 'params' => $params];
            };
            if ($this->isOpen($day)) {
                if ($lastIn->gte($end)) {
                    continue;
                }
                $next = isset($windows[$i + 1]) ? CarbonImmutable::parse($windows[$i + 1]['expected_start'], 'UTC') : null;
                $add('reminder_out', $end, ['time' => $clock($end)]);
                foreach (self::OVERDUE as $minutes) {
                    if (! $next || $end->addMinutes($minutes)->lt($next)) {
                        $add('reminder_out_missing', $end->addMinutes($minutes), ['time' => $clock($end)]);
                    }
                }
            } elseif ($count <= $i) {
                // Le système ne mesure le retard que sur la première plage.
                $grace = $i === 0 ? (int) $w['grace_minutes'] : 0;
                $add('reminder_before', $start->subMinutes(self::BEFORE), ['time' => $clock($start), 'minutes' => self::BEFORE]);
                $add($grace ? 'reminder_grace' : 'reminder_in', $start, ['time' => $clock($start), 'minutes' => $grace]);
                if ($grace > self::BEFORE) {
                    $add('reminder_last_call', $start->addMinutes($grace - self::BEFORE), ['minutes' => self::BEFORE]);
                }
                if ($i === 0) {
                    $add('reminder_late', $start->addMinutes($grace + 1), ['time' => $clock($start)]);
                }
            }
        }

        return $list;
    }
}
