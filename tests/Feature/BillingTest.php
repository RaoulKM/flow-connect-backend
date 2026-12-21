<?php

namespace Tests\Feature;

use App\Services\Company\BillingService;
use App\Support\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class BillingTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    private string $org;

    protected function setUp(): void
    {
        parent::setUp();
        config(['flow.demo' => true, 'flow.webhook_secret' => 'test-only-webhook-secret-0000000000000000']);
        $this->travelTo('2026-03-01 10:00:00');
        $r = $this->postJson('/api/v1/auth/register', [
            'organization' => 'Demo', 'name' => 'Admin', 'email' => 'a@example.test', 'password' => 'StrongPassword!2026',
        ])->assertCreated();
        $this->token = $r->json('data.token');
        $this->org = $r->json('data.account.org_id');
    }

    private function plan(string $code, int $price, int $members = 10, bool $dynamic = true): string
    {
        return Store::add('plans', [
            'code' => $code, 'name' => $code, 'price_minor' => $price, 'currency' => 'XAF',
            'max_members' => $members, 'max_sites' => 2, 'dynamic' => $dynamic,
        ]);
    }

    /** La session dure 12 h : après un saut dans le temps, on la prolonge. */
    private function api()
    {
        DB::table('sessions')->update(['expires_at' => now()->addHour()]);

        return $this->withToken($this->token);
    }

    private function checkout(string $plan)
    {
        return $this->api()->postJson('/api/v1/company/billing/checkout', ['plan_id' => $plan]);
    }

    private function confirm(string $id): void
    {
        $p = DB::table('payment_intents')->find($id);
        $json = json_encode(['event_id' => 'e-'.$id, 'reference' => $id, 'provider_ref' => $p->provider_ref, 'status' => 'PAID', 'amount' => $p->amount, 'currency' => $p->currency]);
        $ts = (string) time();
        $this->call('POST', '/api/v1/webhooks/payment', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_FLOW_TIMESTAMP' => $ts,
            'HTTP_X_FLOW_SIGNATURE' => hash_hmac('sha256', $ts.'.'.$json, config('flow.webhook_secret')),
        ], $json)->assertOk();
    }

    private function buy(string $plan): int
    {
        $id = $this->checkout($plan)->assertCreated()->json('data.id');
        $this->confirm($id);

        return DB::table('payment_intents')->where('id', $id)->value('amount');
    }

    private function state(): array
    {
        $d = $this->api()->getJson('/api/v1/company/subscription')->assertOk()->json('data');

        return [$d['state'], substr((string) $d['end_at'], 0, 10)];
    }

    private function site(string $name)
    {
        return $this->api()->postJson('/api/v1/company/sites', ['name' => $name, 'timezone' => 'UTC']);
    }

    public function test_trial_has_limits_then_grace_then_blocks_additions_only(): void
    {
        $this->assertSame(['TRIAL', '2026-03-15'], $this->state());
        $site = $this->site('1')->assertCreated()->json('data.id');
        $this->site('2')->assertCreated();
        $this->site('3')->assertStatus(409)->assertJsonPath('error.code', 'LIMIT');
        $static = $this->api()->postJson('/api/v1/company/qr/stations', ['site_id' => $site, 'mode' => 'STATIC'])->assertCreated()->json('data.id');

        $this->travelTo('2026-03-16 10:00:00');
        $this->assertSame('GRACE', $this->state()[0]);
        $this->api()->postJson('/api/v1/company/export-jobs', ['format' => 'csv'])->assertStatus(202);

        $this->travelTo('2026-03-23 10:00:00');
        $this->assertSame('EXPIRED', $this->state()[0]);
        $this->api()->postJson('/api/v1/company/employees', ['name' => 'E', 'category' => 'STAFF', 'site_ids' => [$site]])->assertStatus(403)->assertJsonPath('error.code', 'SUBSCRIPTION_EXPIRED');
        $this->api()->postJson('/api/v1/company/export-jobs', ['format' => 'csv'])->assertStatus(403);
        $this->api()->patchJson("/api/v1/company/qr/stations/$static", ['mode' => 'DYNAMIC'])->assertStatus(403);
        // Le pointage statique et l'historique restent ouverts.
        $this->api()->getJson("/api/v1/company/qr/stations/$static/current")->assertOk();
        $this->api()->getJson('/api/v1/company/reports/attendance')->assertOk();
    }

    public function test_payment_keeps_trial_days_and_renewal_adds_a_month(): void
    {
        $a = $this->plan('A', 3000);
        $this->buy($a);
        $this->assertSame(['ACTIVE', '2026-04-15'], $this->state());
        $this->buy($a);
        $this->assertSame(['ACTIVE', '2026-05-15'], $this->state());

        $this->travelTo('2026-05-18 10:00:00');
        $this->assertSame('GRACE', $this->state()[0]);
        $this->buy($a);
        $this->assertSame(['ACTIVE', '2026-06-15'], $this->state());

        $this->travelTo('2026-08-01 10:00:00');
        $this->assertSame('EXPIRED', $this->state()[0]);
        $this->buy($a);
        $this->assertSame(['ACTIVE', '2026-09-01'], $this->state());
        $this->assertSame(1, DB::table('subscriptions')->count());
    }

    public function test_upgrade_deducts_paid_days_once(): void
    {
        $a = $this->plan('A', 3000);
        $b = $this->plan('B', 6000);
        $this->travelTo('2026-04-01 10:00:00'); // Essai terminé : la période part du paiement.
        $this->buy($a);
        $this->travelTo('2026-04-16 10:00:00'); // Moitié du mois utilisée.
        $first = $this->checkout($b)->assertCreated()->json('data.id');
        $second = $this->checkout($b)->assertCreated()->json('data.id');
        $this->assertSame(4500, (int) DB::table('payment_intents')->where('id', $first)->value('amount'));
        $this->confirm($first);
        $this->assertSame(['ACTIVE', '2026-05-16'], $this->state());
        // Le crédit ne compte pas deux fois : 4 500 sur 6 000 donnent trois quarts de mois.
        $this->confirm($second);
        $this->assertSame(['ACTIVE', '2026-06-08'], $this->state());
    }

    public function test_credit_larger_than_the_new_price_is_not_lost(): void
    {
        $a = $this->plan('A', 3000);
        $b = $this->plan('B', 4000);
        $this->travelTo('2026-04-01 10:00:00');
        $this->buy($a);
        $this->buy($a);
        $this->checkout($b)->assertCreated()->assertJsonPath('data.mode', 'FREE');
        $this->assertSame(0, DB::table('payment_intents')->where('plan_id', $b)->count());
        $this->assertSame('ACTIVE', $this->state()[0]);
        $this->assertGreaterThan('2026-05-14', $this->state()[1]); // 6 000 payés, soit un mois et demi.
    }

    public function test_downgrade_waits_for_the_end_and_checks_the_size(): void
    {
        $a = $this->plan('A', 3000);
        $low = $this->plan('LOW', 1000, 10, false);
        $tiny = $this->plan('TINY', 500, 1);
        $this->travelTo('2026-04-01 10:00:00');
        $this->buy($a);
        $site = $this->site('1')->json('data.id');
        foreach ([1, 2] as $n) {
            $this->api()->postJson('/api/v1/company/employees', ['name' => "E$n", 'category' => 'STAFF', 'site_ids' => [$site]])->assertCreated();
        }
        $this->checkout($tiny)->assertStatus(409)->assertJsonPath('error.code', 'PLAN_TOO_SMALL');
        $this->buy($low);
        $billing = app(BillingService::class);
        $this->assertSame('A', $billing->status($this->org)->plan['name']);
        $this->checkout($a)->assertStatus(409)->assertJsonPath('error.code', 'PLAN_SCHEDULED');
        $this->travelTo('2026-05-02 10:00:00');
        $this->assertSame('LOW', $billing->status($this->org)->plan['name']);
        $this->assertSame(['ACTIVE', '2026-06-01'], $this->state());
    }

    public function test_free_plan_starts_without_payment(): void
    {
        $free = $this->plan('FREE', 0);
        $this->checkout($free)->assertCreated()->assertJsonPath('data.mode', 'FREE');
        $this->assertSame(['ACTIVE', ''], $this->state());
        $this->assertSame(0, DB::table('payment_intents')->count());
        $this->checkout($free)->assertStatus(409);
        $this->travelTo('2027-03-01 10:00:00');
        $this->assertSame('ACTIVE', $this->state()[0]);
    }

    private function promo(array $v): void
    {
        Store::add('promos', $v);
    }

    private function pay(string $plan, string $code)
    {
        return $this->api()->postJson('/api/v1/company/billing/checkout', ['plan_id' => $plan, 'promo' => $code]);
    }

    public function test_promo_reduces_the_price_once_per_company(): void
    {
        $a = $this->plan('A', 3000);
        $this->promo(['code' => 'MOINS20', 'percent' => 20, 'max_uses' => 5]);
        $this->travelTo('2026-04-01 10:00:00');
        $this->api()->postJson('/api/v1/company/billing/promo', ['plan_id' => $a, 'code' => ' moins20 '])->assertOk()->assertJsonPath('data.percent', 20);
        $first = $this->pay($a, 'moins20')->assertCreated()->json('data.id');
        $second = $this->pay($a, 'moins20')->assertCreated()->json('data.id');
        $this->assertSame(2400, (int) DB::table('payment_intents')->where('id', $first)->value('amount'));
        $this->confirm($first);
        $this->assertSame(['ACTIVE', '2026-05-01'], $this->state());
        $this->pay($a, 'MOINS20')->assertStatus(409)->assertJsonPath('error.code', 'PROMO_USED');
        // Second paiement ouvert avant : sans remise, 2 400 sur 3 000 donnent 80 % d'un mois.
        $this->confirm($second);
        $this->assertSame(['ACTIVE', '2026-05-26'], $this->state());
        $this->assertSame(1, DB::table('payment_intents')->whereNotNull('promo_id')->count());
    }

    public function test_promo_refused_when_off_ended_full_or_for_another_plan(): void
    {
        $a = $this->plan('A', 3000);
        $b = $this->plan('B', 6000);
        $this->promo(['code' => 'OFF', 'percent' => 10, 'active' => false]);
        $this->promo(['code' => 'OLD', 'percent' => 10, 'ends_at' => '2026-02-28 23:59:59']);
        $this->promo(['code' => 'ONLYB', 'percent' => 10, 'plan_id' => $b]);
        $this->promo(['code' => 'FULL', 'percent' => 10, 'max_uses' => 1]);
        $other = Store::add('organizations', ['code' => 'X', 'name' => 'X']);
        Store::add('payment_intents', ['org_id' => $other, 'plan_id' => $a, 'amount' => 1, 'currency' => 'XAF', 'plan_snapshot' => '{}', 'status' => 'PAID', 'promo_id' => DB::table('promos')->where('code', 'FULL')->value('id')]);
        foreach (['OFF', 'OLD', 'ONLYB', 'FULL', 'NONE'] as $code) {
            $this->pay($a, $code)->assertStatus(409)->assertJsonPath('error.code', 'PROMO_INVALID');
        }
        $this->pay($b, 'ONLYB')->assertCreated();
    }

    public function test_visible_promo_is_shown_with_the_plan(): void
    {
        $a = $this->plan('A', 3000);
        $this->plan('B', 6000);
        $this->plan('FREE', 0);
        $this->promo(['code' => 'TOUS', 'percent' => 10]);
        $this->promo(['code' => 'A100', 'percent' => 100, 'plan_id' => $a, 'max_uses' => 1]);
        $this->promo(['code' => 'SECRET', 'percent' => 90, 'visible' => false]);
        $this->promo(['code' => 'OLD', 'percent' => 80, 'ends_at' => '2026-02-28 23:59:59']);
        $shown = fn () => collect($this->getJson('/api/v1/plans')->assertOk()->json('data'))->mapWithKeys(fn ($p) => [$p['code'] => $p['promos']['month']['code'] ?? null])->all();
        $this->assertEquals(['A' => 'A100', 'B' => 'TOUS', 'FREE' => null], $shown());
        $this->pay($a, 'A100')->assertCreated();
        $this->assertEquals(['A' => 'TOUS', 'B' => 'TOUS', 'FREE' => null], $shown());
        $this->assertSame(['A100'], $this->api()->getJson('/api/v1/company/subscription')->json('data.used_promos'));
    }

    private function yearly(string $plan, array $extra = [])
    {
        return $this->api()->postJson('/api/v1/company/billing/checkout', ['plan_id' => $plan, 'period' => 'year'] + $extra)->assertCreated()->json('data.id');
    }

    public function test_yearly_payment_gives_twelve_months_and_refunds_only_money(): void
    {
        $a = $this->plan('A', 3000);
        $b = $this->plan('B', 6000);
        DB::table('plans')->where('id', $a)->update(['price_year_minor' => 30000]);
        $this->travelTo('2026-04-01 10:00:00');
        $id = $this->yearly($a);
        $this->assertSame(30000, (int) DB::table('payment_intents')->where('id', $id)->value('amount'));
        $this->confirm($id);
        $this->assertSame(['ACTIVE', '2027-04-01'], $this->state());
        $credit = fn () => $this->api()->getJson('/api/v1/company/subscription')->json('data.credit');
        $this->assertSame(30000, $credit());
        // Les mois utilisés comptent au tarif mensuel, à la durée réelle des mois près.
        $this->travelTo('2026-10-01 10:00:00');
        $this->assertEqualsWithDelta(12000, $credit(), 400);
        // Sans prix annuel : douze fois le mois, crédit déduit.
        $id = $this->yearly($b);
        $this->assertEqualsWithDelta(60000, (int) DB::table('payment_intents')->where('id', $id)->value('amount'), 400);
        $this->confirm($id);
        $this->assertSame(['ACTIVE', '2027-10-01'], $this->state());
    }

    public function test_yearly_renewal_is_added_and_promo_period_is_checked(): void
    {
        $a = $this->plan('A', 3000);
        DB::table('plans')->where('id', $a)->update(['price_year_minor' => 30000]);
        $this->promo(['code' => 'MOIS', 'percent' => 50, 'period' => 'month']);
        $this->promo(['code' => 'AN', 'percent' => 10, 'period' => 'year']);
        $this->travelTo('2026-04-01 10:00:00');
        $this->buy($a);
        $this->api()->postJson('/api/v1/company/billing/checkout', ['plan_id' => $a, 'period' => 'year', 'promo' => 'MOIS'])->assertStatus(409);
        $this->pay($a, 'AN')->assertStatus(409);
        $promos = $this->getJson('/api/v1/plans')->json('data.0.promos');
        $this->assertSame(['MOIS', 'AN'], [$promos['month']['code'], $promos['year']['code']]);
        $id = $this->yearly($a, ['promo' => 'AN']);
        $this->assertSame(27000, (int) DB::table('payment_intents')->where('id', $id)->value('amount'));
        $this->confirm($id);
        $this->assertSame(['ACTIVE', '2027-05-01'], $this->state());
        $this->api()->postJson('/api/v1/company/billing/checkout', ['plan_id' => $a, 'period' => 'week'])->assertStatus(422);
    }

    public function test_gifts_are_never_refunded_as_credit(): void
    {
        $a = $this->plan('A', 3000);
        $b = $this->plan('B', 6000);
        $this->promo(['code' => 'GRATUIT', 'percent' => 100]);
        // 14 jours d'essai restants, puis un mois payé : seul l'argent versé est déductible.
        $this->buy($a);
        $credit = fn () => $this->api()->getJson('/api/v1/company/subscription')->json('data.credit');
        $this->assertSame(3000, $credit());
        $this->pay($a, 'GRATUIT')->assertCreated()->assertJsonPath('data.status', 'PAID');
        $this->assertSame(['ACTIVE', '2026-05-15'], $this->state());
        $this->assertSame(3000, $credit());
        $this->pay($a, 'GRATUIT')->assertStatus(409);
        $this->assertSame(3000, $this->buy($b));
    }

    public function test_only_super_admin_manages_promos(): void
    {
        $this->api()->getJson('/api/v1/admin/promos')->assertStatus(403);
        DB::table('accounts')->update(['role' => 'SUPER_ADMIN', 'org_id' => null]);
        $id = $this->api()->postJson('/api/v1/admin/promos', ['code' => ' noel-26 ', 'percent' => 25, 'ends_at' => '2026-03-01'])->assertCreated()->json('data.id');
        $this->api()->postJson('/api/v1/admin/promos', ['code' => 'NOEL-26', 'percent' => 25])->assertStatus(422);
        $this->api()->postJson('/api/v1/admin/promos', ['code' => 'TROP', 'percent' => 101])->assertStatus(422);
        $this->api()->patchJson("/api/v1/admin/promos/$id", ['active' => false, 'ends_at' => null])->assertOk();
        $row = $this->api()->getJson('/api/v1/admin/promos')->assertOk()->json('data.data.0');
        $this->assertSame(['NOEL-26', 0, null], [$row['code'], (int) $row['uses'], $row['ends_at']]);
        $this->assertEquals(0, $row['active']);
        $plan = ['code' => 'P', 'name' => 'P', 'price_minor' => 100, 'currency' => 'XAF', 'max_members' => 1, 'max_sites' => 1, 'dynamic' => true];
        $this->api()->postJson('/api/v1/admin/plans', $plan + ['price_year_minor' => 1201])->assertStatus(422);
        $p = $this->api()->postJson('/api/v1/admin/plans', $plan + ['price_year_minor' => 1000])->assertCreated()->json('data.id');
        $this->api()->patchJson("/api/v1/admin/plans/$p", ['price_minor' => 80])->assertStatus(422);
        $this->api()->patchJson("/api/v1/admin/plans/$p", ['price_minor' => 80, 'price_year_minor' => null])->assertOk();
    }

    public function test_reminders_go_out_at_seven_and_one_day(): void
    {
        config(['flow.invitation_delivery' => 'smtp']);
        Mail::shouldReceive('raw')->twice();
        foreach (['2026-03-07', '2026-03-08', '2026-03-09', '2026-03-14', '2026-03-15'] as $day) {
            $this->travelTo($day.' 08:00:00');
            $this->artisan('flow:billing-reminders')->assertSuccessful();
        }
    }
}
