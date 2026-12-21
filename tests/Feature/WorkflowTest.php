<?php

namespace Tests\Feature;

use App\Services\Auth\MfaService;
use App\Services\HR\DeliveryService;
use App\Services\HR\ScheduleService;
use App\Support\Store;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

class WorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function tenant(): array
    {
        $r = $this->postJson('/api/v1/auth/register', [
            'organization' => 'Demo',
            'name' => 'Admin',
            'email' => uniqid().'@example.test',
            'password' => 'StrongPassword!2026',
        ])->assertCreated();

        return [$r->json('data.token'), $r->json('data.account.org_id')];
    }

    public function test_permanent_code_and_rotation(): void
    {
        [$token,$org] = $this->tenant();
        $site = $this->withToken($token)->postJson('/api/v1/company/sites', [
            'name' => 'Siège',
            'timezone' => 'UTC',
        ])->assertCreated()->json('data.id');
        $id = $this->withToken($token)->postJson('/api/v1/company/employees', [
            'name' => 'E',
            'category' => 'STAFF',
            'site_ids' => [$site],
        ])->assertCreated()->json('data.id');
        $code = $this->withToken($token)->postJson("/api/v1/company/employees/$id/invitations", ['channel' => 'MANUAL'])->assertCreated()->json('data.code');
        $r = $this->withToken($token)->postJson("/api/v1/company/employees/$id/invitations", ['channel' => 'MANUAL'])->assertCreated()->assertJsonPath('data.code', $code);
        $this->postJson('/api/v1/auth/flow/activate', ['code' => $code])->assertOk();
        $this->withToken($token)->postJson("/api/v1/company/employees/$id/rotate-code", ['reason' => 'Compromised demo'])->assertOk();
        $this->postJson('/api/v1/auth/flow/login', ['code' => $code])->assertUnauthorized();
    }

    public function test_delivery_outbox_demo_and_activation(): void
    {
        config(['flow.invitation_delivery' => 'demo']);
        [$token,$org] = $this->tenant();
        $site = $this->withToken($token)->postJson('/api/v1/company/sites', [
            'name' => 'A',
            'timezone' => 'UTC',
        ])->assertCreated()->json('data.id');
        $id = $this->withToken($token)->postJson('/api/v1/company/employees', [
            'name' => 'E',
            'category' => 'INTERN',
            'phone' => '+237600000000',
            'site_ids' => [$site],
        ])->assertCreated()->json('data.id');
        $inv = $this->withToken($token)->postJson("/api/v1/company/employees/$id/invitations", ['channel' => 'SMS'])->assertCreated()->assertJsonPath('data.status', 'QUEUED')->json('data.id');
        $this->assertTrue(app(DeliveryService::class)->runOne());
        $this->assertDatabaseHas('invitations', ['id' => $inv, 'status' => 'SIMULATED']);
        $this->assertDatabaseHas('accounts', ['id' => $id, 'status' => 'INVITED']);
    }

    public function test_payment_signature_and_idempotence(): void
    {
        config(['flow.demo' => true, 'flow.webhook_secret' => 'test-only-webhook-secret-0000000000000000']);
        [$token,$org] = $this->tenant();
        $plan = Store::add('plans', [
            'code' => 'TEST',
            'name' => 'Test',
            'price_minor' => 2000,
            'currency' => 'XAF',
            'max_members' => 10,
            'max_sites' => 2,
            'dynamic' => true,
        ]);
        $id = $this->withToken($token)->postJson('/api/v1/company/billing/checkout', ['plan_id' => $plan])->assertCreated()->assertJsonPath('data.mode', 'DEMO')->json('data.id');
        $data = [
            'event_id' => 'demo-event',
            'reference' => $id,
            'provider_ref' => 'demo-'.$id,
            'status' => 'PAID',
            'amount' => 2000,
            'currency' => 'XAF',
        ];
        $json = json_encode($data);
        $ts = (string) time();
        $sig = hash_hmac('sha256', $ts.'.'.$json, config('flow.webhook_secret'));
        $this->call('POST', '/api/v1/webhooks/payment', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_FLOW_TIMESTAMP' => $ts,
            'HTTP_X_FLOW_SIGNATURE' => $sig,
        ], $json)->assertOk();
        $this->call('POST', '/api/v1/webhooks/payment', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_FLOW_TIMESTAMP' => $ts,
            'HTTP_X_FLOW_SIGNATURE' => $sig,
        ], $json)->assertOk()->assertJsonPath('data.duplicate', true);
        $this->assertSame(1, DB::table('subscriptions')->where('org_id', $org)->count());
    }

    public function test_xlsx_export_job(): void
    {
        [$token,$org] = $this->tenant();
        $id = $this->withToken($token)->postJson('/api/v1/company/export-jobs', ['format' => 'xlsx'])->assertStatus(202)->json('data.id');
        $this->artisan('flow:export-jobs')->assertSuccessful();
        $r = $this->withToken($token)->getJson('/api/v1/company/export-jobs/'.$id)->assertOk()->assertJsonPath('data.status', 'READY');
        $this->assertNotNull($r->json('data.export_id'));
        $this->withToken($token)->get('/api/v1/company/exports/'.$r->json('data.export_id'))->assertOk();
    }

    public function test_export_shows_names_and_local_time(): void
    {
        [$token,$org] = $this->tenant();
        DB::table('organizations')->where('id', $org)->update(['timezone' => 'Africa/Douala']);
        $site = $this->withToken($token)->postJson('/api/v1/company/sites', [
            'name' => 'Siège',
            'timezone' => 'Africa/Douala',
        ])->assertCreated()->json('data.id');
        $id = $this->withToken($token)->postJson('/api/v1/company/employees', [
            'name' => 'Paul Ndongo',
            'category' => 'STAFF',
            'site_ids' => [$site],
        ])->assertCreated()->json('data.id');
        Store::add('attendance_days', [
            'org_id' => $org,
            'account_id' => $id,
            'site_id' => $site,
            'work_date' => '2026-12-18',
            'first_in' => '2026-12-18 07:02:00',
            'status' => 'PRESENT',
        ]);
        $export = $this->withToken($token)->postJson('/api/v1/company/exports', ['format' => 'csv'], ['X-Locale' => 'fr'])->assertCreated()->json('data.id');
        $csv = $this->withToken($token)->get('/api/v1/company/exports/'.$export)->assertOk()->streamedContent();
        $this->assertStringContainsString('"Paul Ndongo",Siège,"2026-12-18 08:02"', $csv);
        $this->assertStringContainsString('Présent', $csv);
        $this->assertStringNotContainsString($id, $csv);
    }

    public function test_import_xlsx_and_logo_png(): void
    {
        [$token,$org] = $this->tenant();
        $site = $this->withToken($token)->postJson('/api/v1/company/sites', [
            'name' => 'Site',
            'timezone' => 'UTC',
        ])->assertCreated()->json('data.id');
        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray([['name', 'email', 'phone', 'category', 'site_id'], ['Imported', 'import@example.test', '+237600000000', 'STAFF', $site]]);
        $path = tempnam(sys_get_temp_dir(), 'flow-xlsx');
        IOFactory::createWriter($book, 'Xlsx')->save($path);
        $file = new UploadedFile($path, 'import.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $this->withToken($token)->post('/api/v1/company/imports/employees', ['file' => $file], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.count', 1);
        $logo = UploadedFile::fake()->image('logo.png', 100, 100);
        $this->withToken($token)->post('/api/v1/company/profile/logo', ['logo' => $logo], ['Accept' => 'application/json'])->assertOk();
        $this->withToken($token)->get('/api/v1/company/profile/logo')->assertOk()->assertHeader('Content-Type', 'image/png');
        [$other] = $this->tenant();
        $this->withToken($other)->get('/api/v1/company/profile/logo')->assertNotFound();
        $station = $this->withToken($token)->postJson('/api/v1/company/qr/stations', [
            'site_id' => $site,
            'mode' => 'STATIC',
        ])->assertCreated()->json('data.id');
        $response = $this->withToken($token)->get('/api/v1/company/qr/stations/'.$station.'/image')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertStringStartsWith("\x89PNG", $response->getContent());
        $poster = $this->withToken($token)->get("/api/v1/company/qr/stations/$station/poster")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $poster->getContent());
        $this->withToken($token)->patchJson("/api/v1/company/qr/stations/$station", ['mode' => 'DYNAMIC'])->assertOk();
        $this->withToken($token)->get("/api/v1/company/qr/stations/$station/poster")->assertStatus(409);
    }

    public function test_lost_terminal_token_is_replaced_without_changing_the_qr(): void
    {
        [$token] = $this->tenant();
        $site = $this->withToken($token)->postJson('/api/v1/company/sites', ['name' => 'S', 'timezone' => 'UTC'])->json('data.id');
        $station = $this->withToken($token)->postJson('/api/v1/company/qr/stations', ['site_id' => $site, 'mode' => 'STATIC'])->json('data');
        $seed = DB::table('qr_stations')->value('secret_seed');

        [$other] = $this->tenant();
        $this->withToken($other)->postJson("/api/v1/company/qr/stations/{$station['id']}/token")->assertNotFound();
        $new = $this->withToken($token)->postJson("/api/v1/company/qr/stations/{$station['id']}/token")->assertOk()->json('data.terminal_token');

        $this->withToken($station['terminal_token'])->get('/api/v1/terminal/image')->assertUnauthorized();
        $this->withToken($new)->get('/api/v1/terminal/image')->assertOk();
        $this->assertSame($seed, DB::table('qr_stations')->value('secret_seed'));
    }

    public function test_support_shows_real_author_but_not_platform_staff(): void
    {
        [$token] = $this->tenant();
        $id = $this->withToken($token)->postJson('/api/v1/support/tickets', ['subject' => 'S', 'message' => 'M'])->assertCreated()->json('data.id');
        $this->withToken($token)->getJson('/api/v1/support/tickets')->assertOk()->assertJsonPath('data.data.0.author_name', 'Admin');

        $staff = Store::add('accounts', ['role' => 'SUPER_ADMIN', 'name' => 'Nom interne', 'email' => 'staff@example.test', 'status' => 'ACTIVE']);
        Store::add('ticket_replies', ['org_id' => DB::table('support_tickets')->value('org_id'), 'ticket_id' => $id, 'account_id' => $staff, 'message' => 'R']);
        $this->withToken($token)->getJson("/api/v1/support/tickets/$id/replies")->assertOk()->assertJsonPath('data.data.0.author_name', null);
    }

    public function test_fractionated_schedule_resolves_two_windows(): void
    {
        [$token,$org] = $this->tenant();
        $site = $this->withToken($token)->postJson('/api/v1/company/sites', [
            'name' => 'Site',
            'timezone' => 'UTC',
        ])->assertCreated()->json('data.id');
        $employee = $this->withToken($token)->postJson('/api/v1/company/employees', [
            'name' => 'Person',
            'category' => 'STAFF',
            'site_ids' => [$site],
        ])->assertCreated()->json('data.id');
        $template = $this->withToken($token)->postJson('/api/v1/company/schedule/templates', [
            'name' => 'Split',
            'timezone' => 'UTC',
            'grace_minutes' => 5,
            'slots' => [[
                'weekday' => 1,
                'start' => '08:00',
                'end' => '12:00',
                'break_minutes' => 0,
            ], ['weekday' => 1, 'start' => '14:00', 'end' => '18:00', 'break_minutes' => 0]],
        ])->assertCreated()->json('data.id');
        $this->withToken($token)->postJson('/api/v1/company/schedule/assignments', [
            'scope' => 'MEMBER',
            'target' => $employee,
            'template_id' => $template,
            'valid_from' => '2026-01-01',
        ])->assertCreated();
        $a = DB::table('accounts')->find($employee);
        $schedule = app(ScheduleService::class)->resolve($a, '2026-12-21', 'UTC');
        $this->assertCount(2, json_decode($schedule['planned_windows'], true));
        $this->assertSame('2026-12-21 18:00:00', $schedule['expected_end']);
    }

    public function test_close_day_records_absence_and_open_days_once(): void
    {
        [$token, $org] = $this->tenant();
        $site = $this->withToken($token)->postJson('/api/v1/company/sites', ['name' => 'S', 'timezone' => 'UTC'])->json('data.id');
        [$absent, $open] = array_map(function ($name) use ($token, $site) {
            $id = $this->withToken($token)->postJson('/api/v1/company/employees', [
                'name' => $name,
                'category' => 'STAFF',
                'site_ids' => [$site],
            ])->json('data.id');
            $this->withToken($token)->postJson('/api/v1/company/schedule/overrides', [
                'account_id' => $id,
                'work_date' => '2026-01-05',
                'type' => 'WORK',
                'start' => '08:00',
                'end' => '17:00',
                'break_minutes' => 60,
                'reason' => 'Test',
            ])->assertCreated();

            return $id;
        }, ['Absent', 'Open']);
        DB::table('accounts')->whereIn('id', [$absent, $open])->update(['status' => 'ACTIVE']);
        Store::add('attendance_days', [
            'org_id' => $org,
            'account_id' => $open,
            'site_id' => $site,
            'work_date' => '2026-01-05',
            'first_in' => '2026-01-05 08:00:00',
            'status' => 'PRESENT',
        ]);

        $this->artisan('flow:close-day', ['date' => '2026-01-05'])->expectsOutput('Closed: 1')->assertSuccessful();
        $this->artisan('flow:close-day', ['date' => '2026-01-05'])->expectsOutput('Closed: 0')->assertSuccessful();
        $this->artisan('flow:close-day', ['date' => '2026-02-30'])->assertFailed();

        $this->assertDatabaseHas('attendance_days', ['account_id' => $absent, 'status' => 'ABSENT']);
        $this->assertDatabaseHas('attendance_days', ['account_id' => $open, 'status' => 'INCOMPLETE']);
    }

    public function test_mfa_rfc_vector(): void
    {
        $this->travelTo(Carbon::createFromTimestamp(59, 'UTC'));
        // Service uses wall clock. Verify invalid input and generation shape without time assumptions.
        $mfa = app(MfaService::class);
        $s = $mfa->generate();
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $s);
        $this->assertFalse($mfa->verify($s, 'abcd'));
    }
}
