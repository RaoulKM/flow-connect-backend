<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReminderTest extends TestCase
{
    use RefreshDatabase;

    private string $admin;

    private string $employee;

    private string $payload;

    private string $id;

    private array $tokens = [];

    /** Douala est à UTC+1 : 08:00 locale = 07:00 UTC. Le 2 mars 2026 est un lundi. */
    private function team(array $slots, int $grace = 10): void
    {
        $this->travelTo('2026-03-01 10:00:00');
        $this->admin = $this->postJson('/api/v1/auth/register', ['organization' => 'Demo', 'name' => 'Admin', 'email' => uniqid().'@example.test', 'password' => 'StrongPassword!2026', 'timezone' => 'Africa/Douala'])->assertCreated()->json('data.token');
        $site = $this->admin('post', 'company/sites', ['name' => 'Siège', 'timezone' => 'Africa/Douala'])->json('data.id');
        $this->id = $this->admin('post', 'company/employees', ['name' => 'Paul', 'category' => 'STAFF', 'site_ids' => [$site]])->json('data.id');
        $code = $this->admin('post', "company/employees/$this->id/invitations", ['channel' => 'MANUAL'])->json('data.code');
        $this->postJson('/api/v1/auth/flow/activate', ['code' => $code])->assertOk();
        $station = $this->admin('post', 'company/qr/stations', ['site_id' => $site, 'mode' => 'STATIC'])->json('data.terminal_token');
        $this->payload = $this->withToken($station)->getJson('/api/v1/terminal/current')->assertOk()->json('data.payload');
        $all = [];
        foreach (range(1, 5) as $weekday) {
            foreach ($slots as [$start, $end]) {
                $all[] = ['weekday' => $weekday, 'start' => $start, 'end' => $end, 'break_minutes' => 0];
            }
        }
        $template = $this->admin('post', 'company/schedule/templates', ['name' => 'Jour', 'timezone' => 'Africa/Douala', 'grace_minutes' => $grace, 'slots' => $all])->json('data.id');
        $this->admin('post', 'company/schedule/assignments', ['template_id' => $template, 'scope' => 'ORG', 'valid_from' => '2026-01-01']);
        $this->employee = $code;
    }

    private function admin(string $method, string $path, array $data)
    {
        return $this->withToken($this->admin)->{$method.'Json'}('/api/v1/'.$path, $data)->assertCreated();
    }

    private function asEmployee(): self
    {
        // Une connexion par jour : la limite de tentatives bloquerait une connexion par scan.
        $token = $this->tokens[$this->employee.now()->toDateString()] ??= $this->postJson('/api/v1/auth/flow/login', ['code' => $this->employee])->assertOk()->json('data.token');

        return $this->withToken($token);
    }

    private function scan()
    {
        return $this->asEmployee()->postJson('/api/v1/employee/attendance/scans', ['payload' => $this->payload, 'idempotency_key' => (string) Str::uuid()]);
    }

    /** Le planificateur tourne chaque minute ; renvoie [heure UTC => clé]. */
    private function run_minutes(string $from, string $to): array
    {
        $before = DB::table('notifications')->pluck('id');
        for ($at = strtotime("$from UTC"); $at <= strtotime("$to UTC"); $at += 60) {
            $this->travelTo(gmdate('Y-m-d H:i:s', $at));
            $this->artisan('flow:reminders')->assertSuccessful();
        }

        return DB::table('notifications')->whereNotIn('id', $before)->orderBy('created_at')->get()->mapWithKeys(fn ($n) => [substr($n->created_at, 11, 5) => $n->key])->all();
    }

    public function test_reminders_follow_the_day_and_stop_once_scanned(): void
    {
        $this->team([['08:00', '17:00']]);
        $this->assertSame([
            '06:55' => 'reminder_before', '07:00' => 'reminder_grace', '07:05' => 'reminder_last_call', '07:11' => 'reminder_late',
        ], $this->run_minutes('2026-03-02 06:50', '2026-03-02 07:30'));
        $this->asEmployee()->getJson('/api/v1/employee/notifications', ['X-Locale' => 'fr'])->assertJsonFragment(['message' => 'Il est 08:00, l’heure de début. Pointez votre arrivée : dans 10 minutes, vous serez en retard.']);

        $this->scan()->assertOk()->assertJsonPath('data.kind', 'IN');
        $this->assertSame(['16:00' => 'reminder_out', '16:05' => 'reminder_out_missing'], $this->run_minutes('2026-03-02 15:50', '2026-03-02 16:10'));
        $this->scan()->assertOk()->assertJsonPath('data.kind', 'OUT');
        $this->assertSame([], $this->run_minutes('2026-03-02 16:11', '2026-03-02 17:10'));

        // Le lendemain : une arrivée à l'heure arrête les rappels. Samedi : aucun horaire.
        $this->travelTo('2026-03-03 06:57:00');
        $this->scan()->assertOk()->assertJsonPath('data.kind', 'IN');
        $this->assertSame([], $this->run_minutes('2026-03-03 06:58', '2026-03-03 07:15'));
        $this->assertSame([], $this->run_minutes('2026-03-07 06:50', '2026-03-07 07:15'));
    }

    public function test_company_can_turn_reminders_off(): void
    {
        $this->team([['08:00', '17:00']]);
        DB::table('organizations')->update(['notifications_enabled' => false]);
        $this->assertSame([], $this->run_minutes('2026-03-02 06:54', '2026-03-02 07:01'));
        $this->asEmployee()->getJson('/api/v1/employee/attendance/next')->assertOk()->assertJsonPath('data.reminders', []);
    }

    public function test_system_chooses_check_in_then_check_out(): void
    {
        $this->team([['08:00', '17:00']]);
        $this->travelTo('2026-03-02 07:00:00');
        $next = fn () => $this->asEmployee()->getJson('/api/v1/employee/attendance/next')->assertOk();
        $next()->assertJsonPath('data.kind', 'IN')->assertJsonPath('data.reminders.0.at', '2026-03-02T07:05:00Z');
        $this->asEmployee()->postJson('/api/v1/employee/attendance/scans', ['payload' => $this->payload, 'kind' => 'OUT', 'idempotency_key' => (string) Str::uuid()])->assertConflict()->assertJsonPath('error.code', 'NOT_IN');

        $this->scan()->assertOk()->assertJsonPath('data.kind', 'IN');
        $this->travel(2)->minutes();
        $this->scan()->assertConflict()->assertJsonPath('error.code', 'DUPLICATE_SCAN');
        $next()->assertJsonPath('data.kind', 'OUT')->assertJsonPath('data.reminders.0.at', '2026-03-02T16:00:00Z');

        $this->travelTo('2026-03-02 16:01:00');
        $this->scan()->assertOk()->assertJsonPath('data.kind', 'OUT');
        $next()->assertJsonPath('data.kind', null)->assertJsonPath('data.reminders.0.at', '2026-03-03T06:55:00Z');
        $this->scan()->assertConflict()->assertJsonPath('error.code', 'DAY_DONE');
    }

    public function test_forgotten_check_out_does_not_swallow_the_next_morning(): void
    {
        $this->team([['08:00', '17:00']]);
        $this->travelTo('2026-03-02 07:00:00');
        $this->scan()->assertOk();
        $this->travelTo('2026-03-03 07:00:00');
        $this->asEmployee()->getJson('/api/v1/employee/attendance/next')->assertJsonPath('data.kind', 'IN');
        $this->scan()->assertOk()->assertJsonPath('data.kind', 'IN');
        $this->assertDatabaseHas('attendance_days', ['account_id' => $this->id, 'status' => 'INCOMPLETE', 'last_out' => null]);
        $this->travelTo('2026-03-03 16:00:00');
        $this->scan()->assertOk()->assertJsonPath('data.kind', 'OUT');
    }

    public function test_arrival_long_after_the_planned_end_can_still_check_out(): void
    {
        $this->team([['08:00', '12:00']]);
        $this->travelTo('2026-03-02 18:30:00');
        $this->scan()->assertOk()->assertJsonPath('data.kind', 'IN');
        $this->travelTo('2026-03-02 22:00:00');
        $this->scan()->assertOk()->assertJsonPath('data.kind', 'OUT');
    }

    public function test_site_position_limits_where_to_scan(): void
    {
        $this->team([['08:00', '17:00']]);
        $site = DB::table('sites')->value('id');
        $next = fn () => $this->asEmployee()->getJson('/api/v1/employee/attendance/next')->json('data.position');
        $this->assertFalse($next());

        $edit = fn (array $v) => $this->withToken($this->admin)->patchJson("/api/v1/company/sites/$site", $v);
        $edit(['latitude' => 3.848])->assertUnprocessable();
        $edit(['latitude' => 3.848, 'longitude' => 11.5021, 'radius_m' => 10])->assertUnprocessable();
        $edit(['latitude' => 3.848, 'longitude' => 11.5021])->assertOk();
        $this->assertTrue($next());
        $edit(['latitude' => null, 'longitude' => null])->assertOk();
        $this->assertFalse($next());
        $edit(['latitude' => 3.848, 'longitude' => 11.5021, 'radius_m' => 100])->assertOk();
        $this->travelTo('2026-03-02 07:00:00');

        $scan = fn (?array $position) => $this->asEmployee()->postJson('/api/v1/employee/attendance/scans', ['payload' => $this->payload, 'idempotency_key' => (string) Str::uuid(), 'position' => $position], ['X-Locale' => 'fr']);
        $at = fn (float $lat, float $accuracy = 10) => ['latitude' => $lat, 'longitude' => 11.5021, 'accuracy' => $accuracy];
        $scan(null)->assertForbidden()->assertJsonPath('error.code', 'POSITION_REQUIRED');
        $scan(['latitude' => 3.848])->assertUnprocessable();
        $scan($at(3.848, 900))->assertForbidden()->assertJsonPath('error.code', 'POSITION_IMPRECISE');
        // 0,0045 degré de latitude = 500 m ; annoncer un GPS flou n'élargit la zone que de 50 m.
        $scan($at(3.8525, 190))->assertForbidden()->assertJsonPath('error.message', 'Vous êtes à 500 m du site « Siège ». Rapprochez-vous pour pointer.');
        $scan($at(4.848))->assertForbidden()->assertJsonPath('error.code', 'TOO_FAR');
        $this->assertDatabaseCount('attendance_events', 0);
        // 122 m mesurés avec 30 m d'incertitude : accepté.
        $scan($at(3.8491, 30))->assertOk()->assertJsonPath('data.kind', 'IN')->assertJsonPath('data.distance_m', 122);

        // Position retirée : le site ne vérifie plus rien.
        DB::table('sites')->update(['latitude' => null]);
        $this->travelTo('2026-03-02 16:00:00');
        $scan(null)->assertOk()->assertJsonPath('data.distance_m', null);
    }

    public function test_night_shift_and_split_day(): void
    {
        $this->team([['22:00', '06:00']], 0);
        $this->assertSame(['20:55' => 'reminder_before', '21:00' => 'reminder_in', '21:01' => 'reminder_late'], $this->run_minutes('2026-03-02 20:54', '2026-03-02 21:02'));
        $this->scan()->assertOk();
        $this->assertSame(['05:00' => 'reminder_out', '05:05' => 'reminder_out_missing'], $this->run_minutes('2026-03-03 04:59', '2026-03-03 05:06'));
        $this->scan()->assertOk()->assertJsonPath('data.kind', 'OUT');

        $this->team([['08:00', '12:00'], ['14:00', '17:00']]);
        $this->travelTo('2026-03-02 07:00:00');
        $this->scan()->assertOk();
        $this->travelTo('2026-03-02 11:00:00');
        $this->scan()->assertOk()->assertJsonPath('data.kind', 'OUT');
        $this->assertSame(['12:55' => 'reminder_before', '13:00' => 'reminder_in'], $this->run_minutes('2026-03-02 12:50', '2026-03-02 13:15'));
        $this->scan()->assertOk()->assertJsonPath('data.kind', 'IN');
        $this->assertSame(['16:00' => 'reminder_out'], $this->run_minutes('2026-03-02 15:59', '2026-03-02 16:02'));
    }
}
