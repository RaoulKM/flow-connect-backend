<?php

namespace App\Services\Employee;

use App\Services\HR\ScheduleService;
use App\Services\Terminal\QrService;
use App\Support\Api;
use App\Support\Store;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ScanService
{
    /** Délai minimal entre l'arrivée et le départ : écarte un double scan involontaire. */
    private const MIN_SECONDS = 10;

    /** Sans choix de l'employé, rescanner juste après l'arrivée ne doit pas enregistrer un départ. */
    private const AUTO_MIN_SECONDS = 300;

    /** Un départ oublié ne bloque plus l'arrivée suivante après ces heures : depuis la fin prévue, depuis l'arrivée, ou sans horaire. */
    private const STALE_HOURS = ['end' => 6, 'arrival' => 12, 'unplanned' => 18];

    /** Marge de mesure accordée, en mètres : au-delà, un GPS annoncé flou élargirait la zone à volonté. */
    private const GPS_MARGIN = 50;

    /** Position trop floue pour juger, sauf si la zone est encore plus large. */
    private const GPS_MAX_ACCURACY = 200;

    public function __construct(private QrService $qr, private ScheduleService $schedule) {}

    /** @param  array{payload: string, kind?: 'IN'|'OUT', idempotency_key: string, position?: ?array{latitude: float, longitude: float, accuracy?: ?float}}  $scan */
    public function record(Request $r, array $scan): object
    {
        return DB::transaction(function () use ($r, $scan) {
            // Verrou par employé : deux scans simultanés passent l'un après l'autre.
            $account = DB::table('accounts')->where('id', Store::actor($r)->id)->lockForUpdate()->first();
            if ($account->status !== 'ACTIVE') {
                Api::fail('forbidden', 403);
            }
            $known = Store::scoped($r, 'attendance_events')
                ->where('account_id', $account->id)
                ->where('idempotency_key', $scan['idempotency_key'])
                ->first();
            if ($known) {
                return $known->kind === ($scan['kind'] ?? $known->kind) ? $known : Api::fail('conflict', 409);
            }

            $station = $this->qr->verify($scan['payload']);
            $site = $this->allowedSite($r, $account, $station);
            $distance = $this->distance($site, $scan['position'] ?? null);
            $now = CarbonImmutable::now('UTC');
            $open = $this->openDay($account);
            $kind = $scan['kind'] ?? ($open ? 'OUT' : 'IN');
            $day = $kind === 'IN'
                ? $this->checkIn($r, $account, $site, $open, $now)
                : $this->checkOut($r, $site, $open, $now, isset($scan['kind']) ? self::MIN_SECONDS : self::AUTO_MIN_SECONDS);

            $id = Store::add('attendance_events', [
                'org_id' => $account->org_id,
                'account_id' => $account->id,
                'site_id' => $site->id,
                'station_id' => $station->id,
                'day_id' => $day,
                'kind' => $kind,
                'occurred_at' => $now,
                'idempotency_key' => $scan['idempotency_key'],
                'distance_m' => $distance,
            ]);
            Store::event($account->org_id, 'scan_accepted', $account->id);
            Store::notify($account->org_id, $account->id, $kind === 'IN' ? 'check_in' : 'check_out');

            return Store::get($r, 'attendance_events', $id);
        });
    }

    /** Pointage attendu : 'IN', 'OUT', ou null quand la journée est finie. */
    public function nextKind(object $account, string $timezone): ?string
    {
        if ($this->openDay($account)) {
            return 'OUT';
        }
        $today = DB::table('attendance_days')->where('account_id', $account->id)->where('work_date', CarbonImmutable::now($timezone)->toDateString())->first();

        return ! $today || $this->canReturn($today) ? 'IN' : null;
    }

    /** Journée en attente d'un départ ; un départ oublié la veille n'en est plus une. */
    private function openDay(object $account): ?object
    {
        $day = DB::table('attendance_days')
            ->where('account_id', $account->id)
            ->whereNotNull('first_in')
            ->whereNull('last_out')
            ->latest('first_in')
            ->first();
        if (! $day) {
            return null;
        }
        $arrival = CarbonImmutable::parse($day->first_in, 'UTC');
        $limit = $day->expected_end
            ? $arrival->addHours(self::STALE_HOURS['arrival'])->max(CarbonImmutable::parse($day->expected_end, 'UTC')->addHours(self::STALE_HOURS['end']))
            : $arrival->addHours(self::STALE_HOURS['unplanned']);

        return $limit->isPast() ? null : $day;
    }

    /** Seul un horaire en plusieurs plages autorise un retour le même jour. */
    private function canReturn(object $day): bool
    {
        return $day->status === 'COMPLETED' && count(json_decode($day->planned_windows ?? '[]', true)) > 1;
    }

    private function allowedSite(Request $r, object $account, object $station): object
    {
        if ($station->org_id !== $account->org_id) {
            Api::fail('qr_invalid');
        }
        $site = Store::get($r, 'sites', $station->site_id);
        $assigned = Store::scoped($r, 'member_sites')
            ->where('account_id', $account->id)
            ->where('site_id', $site->id)
            ->exists();
        if ($site->status !== 'ACTIVE' || ! $assigned) {
            Api::fail('site_denied', 403);
        }

        return $site;
    }

    /** Vrai si l'un des sites de l'employé vérifie la position : l'application la demande alors avant le scan. */
    public function needsPosition(object $account): bool
    {
        return DB::table('member_sites')
            ->join('sites', 'sites.id', '=', 'member_sites.site_id')
            ->where('member_sites.org_id', $account->org_id)
            ->where('member_sites.account_id', $account->id)
            ->where('sites.status', 'ACTIVE')
            ->whereNotNull('sites.latitude')
            ->whereNotNull('sites.longitude')
            ->exists();
    }

    /** Distance au site en mètres, ou null si le site ne vérifie rien. Refuse hors de la zone. */
    private function distance(object $site, ?array $position): ?int
    {
        if ($site->latitude === null || $site->longitude === null) {
            return null;
        }
        if (! $position) {
            Api::fail('position_required', 403);
        }
        $accuracy = (float) ($position['accuracy'] ?? 0);
        if ($accuracy > max(self::GPS_MAX_ACCURACY, $site->radius_m)) {
            Api::fail('position_imprecise', 403);
        }
        [$lat1, $lon1, $lat2, $lon2] = array_map(fn ($x) => deg2rad((float) $x), [$site->latitude, $site->longitude, $position['latitude'], $position['longitude']]);
        $h = sin(($lat2 - $lat1) / 2) ** 2 + cos($lat1) * cos($lat2) * sin(($lon2 - $lon1) / 2) ** 2;
        $meters = (int) round(2 * 6371000 * asin(min(1, sqrt($h))));
        if ($meters - min($accuracy, self::GPS_MARGIN) > $site->radius_m) {
            Api::fail('too_far', 403, ['distance' => $meters < 1000 ? "$meters m" : round($meters / 1000).' km', 'site' => $site->name]);
        }

        return $meters;
    }

    private function checkIn(Request $r, object $account, object $site, ?object $open, CarbonImmutable $now): string
    {
        if ($open) {
            Api::fail('already_in', 409);
        }
        $date = $now->setTimezone($site->timezone)->toDateString();
        $previous = Store::scoped($r, 'attendance_days')
            ->where('account_id', $account->id)
            ->where('work_date', $date)
            ->first();
        if ($previous) {
            if (! $this->canReturn($previous) || $previous->site_id !== $site->id) {
                Api::fail($previous->last_out ? 'day_done' : 'already_in', 409);
            }
            DB::table('attendance_days')->where('id', $previous->id)->update(['last_out' => null, 'status' => 'PRESENT']);

            return $previous->id;
        }

        DB::table('attendance_days')->where('account_id', $account->id)->whereNotNull('first_in')->whereNull('last_out')->update(['status' => 'INCOMPLETE', 'updated_at' => now()]);
        $window = $this->schedule->resolve($account, $date, $site->timezone) ?? [];
        $late = isset($window['expected_start'])
            ? max(0, (int) CarbonImmutable::parse($window['expected_start'], 'UTC')->diffInMinutes($now, false))
            : 0;

        return Store::add('attendance_days', [
            'org_id' => $account->org_id,
            'account_id' => $account->id,
            'site_id' => $site->id,
            'work_date' => $date,
            'first_in' => $now,
            'late_minutes' => $late,
            'status' => $late > ($window['grace_minutes'] ?? 0) ? 'LATE' : 'PRESENT',
        ] + $window);
    }

    private function checkOut(Request $r, object $site, ?object $open, CarbonImmutable $now, int $minSeconds): string
    {
        if (! $open || $open->site_id !== $site->id) {
            Api::fail('not_in', 409);
        }
        if (CarbonImmutable::parse($open->first_in, 'UTC')->diffInSeconds($now) < $minSeconds) {
            Api::fail('duplicate_scan', 409);
        }
        $events = Store::scoped($r, 'attendance_events')->where('day_id', $open->id)->orderBy('occurred_at')->get();
        DB::table('attendance_days')->where('id', $open->id)->update([
            'last_out' => $now,
            'net_minutes' => max(0, $this->grossMinutes($events, $now) - $open->break_minutes),
            'status' => 'COMPLETED',
            'updated_at' => now(),
        ]);

        return $open->id;
    }

    /** Somme des périodes arrivée-départ, la dernière se fermant maintenant. */
    private function grossMinutes(Collection $events, CarbonImmutable $now): int
    {
        $start = null;
        $gross = 0;
        foreach ($events as $event) {
            $at = CarbonImmutable::parse($event->occurred_at, 'UTC');
            if ($event->kind === 'IN') {
                $start = $at;
            } elseif ($start) {
                $gross += (int) $start->diffInMinutes($at);
                $start = null;
            }
        }

        return $start ? $gross + (int) $start->diffInMinutes($now) : $gross;
    }
}
