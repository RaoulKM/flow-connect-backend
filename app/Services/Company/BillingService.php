<?php

namespace App\Services\Company;

use App\Support\Api;
use App\Support\Store;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Parcours : TRIAL (essai) -> ACTIVE (payé) -> GRACE (échéance dépassée, droits gardés) -> EXPIRED (ajouts bloqués).
 * Une entreprise sans abonnement est en essai depuis sa création.
 * Un abonnement ACTIVE dont start_at est futur attend la fin de celui en cours.
 */
class BillingService
{
    /** @return object{state: string, sub: ?object, plan: array, start: CarbonImmutable, end: ?CarbonImmutable, blocked: ?CarbonImmutable, next: ?object} */
    public function status(string $org): object
    {
        $subs = DB::table('subscriptions')->where('org_id', $org)->where('status', 'ACTIVE')->orderByDesc('start_at')->orderByDesc('created_at')->get();
        $sub = $subs->first(fn ($s) => ! CarbonImmutable::parse($s->start_at)->isFuture());
        if ($sub) {
            $plan = json_decode($sub->plan_snapshot, true);
            $start = CarbonImmutable::parse($sub->start_at);
            $end = $sub->end_at ? CarbonImmutable::parse($sub->end_at) : null;
        } else {
            $plan = config('flow.trial');
            $start = CarbonImmutable::parse(DB::table('organizations')->where('id', $org)->value('created_at'));
            $end = $start->addDays($plan['days']);
        }
        $blocked = $end?->addDays(config('flow.grace_days'));
        $state = match (true) {
            ! $end || $end->isFuture() => $sub ? 'ACTIVE' : 'TRIAL',
            $blocked->isFuture() => 'GRACE',
            default => 'EXPIRED',
        };
        $next = $subs->first(fn ($s) => CarbonImmutable::parse($s->start_at)->isFuture());

        return (object) compact('state', 'sub', 'plan', 'start', 'end', 'blocked', 'next');
    }

    public function entitled(string $org, string $feature): void
    {
        $s = $this->status($org);
        if ($s->state === 'EXPIRED') {
            Api::fail('subscription_expired', 403);
        }
        $features = $s->plan['features'] ?? [];
        $features = is_string($features) ? json_decode($features, true) : $features;
        if (! ($feature === 'dynamic' ? $s->plan['dynamic'] : $features[$feature] ?? true)) {
            Api::fail('limit', 403);
        }
    }

    public function limit(string $org, string $resource): void
    {
        $s = $this->status($org);
        if ($s->state === 'EXPIRED') {
            Api::fail('subscription_expired', 403);
        }
        if ($this->usage($org)[$resource] >= $s->plan['max_'.$resource]) {
            Api::fail('limit', 409);
        }
    }

    /** @return array{members: int, sites: int} */
    public function usage(string $org): array
    {
        return [
            'members' => DB::table('accounts')->where('org_id', $org)->where('role', 'EMPLOYEE')->where('status', '!=', 'ARCHIVED')->count(),
            'sites' => DB::table('sites')->where('org_id', $org)->where('status', '!=', 'ARCHIVED')->count(),
        ];
    }

    /** Valeur des jours déjà payés et non utilisés, déduite d'une offre supérieure. */
    public function credit(object $s): int
    {
        return $s->sub ? $this->worth($s->sub) : 0;
    }

    /** Argent encore dû au client : jours restants, moins ce qui a été offert (essai, promo, administrateur). */
    private function worth(object $sub): int
    {
        // external_ref vide : offerte par l'administrateur, donc rien à rendre.
        if (! $sub->external_ref || ! $sub->end_at) {
            return 0;
        }
        $plan = json_decode($sub->plan_snapshot, true);

        return max(0, $this->value($plan['price_minor'], $sub->start_at, CarbonImmutable::parse($sub->end_at)) - ($plan['gift_minor'] ?? 0));
    }

    /** Prix des jours à venir jusqu'à $end, au tarif mensuel. */
    private function value(int $price, CarbonImmutable|string $start, ?CarbonImmutable $end): int
    {
        $from = CarbonImmutable::now()->max(CarbonImmutable::parse($start));
        if (! $end || $end <= $from) {
            return 0;
        }

        return (int) floor($price * $from->diffInSeconds($end) / $end->subMonthNoOverflow()->diffInSeconds($end));
    }

    private function price(object $plan, string $period): int
    {
        $year = 12 * $plan->price_minor;

        return $period === 'year' ? min($year, $plan->price_year_minor ?? $year) : $plan->price_minor;
    }

    /** Ce que l'annuel fait gagner sur douze mois : compté comme offert, donc jamais rendu en argent. */
    private function saving(object $plan, string $period): int
    {
        return $period === 'year' ? 12 * $plan->price_minor - $this->price($plan, 'year') : 0;
    }

    /** Code utilisable par cette entreprise pour cette offre, sinon une erreur. */
    public function promo(string $org, string $code, string $plan, string $period): object
    {
        $p = DB::table('promos')->where('code', strtoupper(trim($code)))->lockForUpdate()->first();
        if (! $p || ! $p->active || ($p->plan_id && $p->plan_id !== $plan) || ($p->period && $p->period !== $period) || ($p->ends_at && CarbonImmutable::parse($p->ends_at)->isPast())
            || ($p->max_uses && $this->redeemed($p->id)->count() >= $p->max_uses)) {
            Api::fail('promo_invalid', 409);
        }
        if ($this->redeemed($p->id)->where('org_id', $org)->exists()) {
            Api::fail('promo_used', 409);
        }

        return $p;
    }

    /** Promos affichées à tous, la plus forte d'abord. */
    public function visiblePromos()
    {
        return DB::table('promos')->where('active', true)->where('visible', true)
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->orderByDesc('percent')->orderBy('id')->get(['id', 'code', 'percent', 'plan_id', 'period', 'ends_at', 'max_uses'])
            ->reject(fn ($p) => $p->max_uses && $this->redeemed($p->id)->count() >= $p->max_uses)
            ->map(fn ($p) => (object) ['code' => $p->code, 'percent' => $p->percent, 'plan_id' => $p->plan_id, 'period' => $p->period, 'ends_at' => $p->ends_at])->values();
    }

    /** Codes déjà consommés par l'entreprise. */
    public function usedPromos(string $org)
    {
        return DB::table('payment_intents')->join('promos', 'promos.id', '=', 'payment_intents.promo_id')
            ->where('payment_intents.org_id', $org)->where('payment_intents.status', 'PAID')->pluck('promos.code');
    }

    private function redeemed(string $promo)
    {
        return DB::table('payment_intents')->where('promo_id', $promo)->where('status', 'PAID');
    }

    /** Paiement confirmé par le prestataire. */
    public function settle(object $intent): void
    {
        DB::transaction(function () use ($intent) {
            DB::table('organizations')->where('id', $intent->org_id)->lockForUpdate()->first();
            $discount = (int) $intent->discount;
            // Deux paiements ouverts avec le même code : la remise ne vaut qu'une fois, le second montant donne sa part de mois.
            if ($intent->promo_id && $this->redeemed($intent->promo_id)->where('org_id', $intent->org_id)->exists()) {
                $discount = 0;
                DB::table('payment_intents')->where('id', $intent->id)->update(['promo_id' => null, 'discount' => 0]);
            }
            $plan = (object) json_decode($intent->plan_snapshot, true);
            $this->activate($intent->org_id, $plan, (int) $intent->amount, $intent->provider_ref, $discount + $this->saving($plan, $intent->period));
        });
    }

    /** Une offre moins chère, ou dans une autre devise, attend la fin de la période payée. */
    private function waits(object $s, object $plan): bool
    {
        return $s->next || ($s->state === 'ACTIVE' && $s->end
            && ($plan->currency !== $s->plan['currency'] || $plan->price_minor < $s->plan['price_minor']));
    }

    /** Appliqué seulement une fois le montant encaissé ; `$paid` peut être réduit du crédit. */
    public function activate(string $org, object $plan, int $paid, ?string $ref = null, int $discount = 0): string
    {
        return DB::transaction(function () use ($org, $plan, $paid, $ref, $discount) {
            DB::table('organizations')->where('id', $org)->lockForUpdate()->first();
            $s = $this->status($org);
            $now = CarbonImmutable::now();
            $last = $s->next ?? $s->sub;
            // Le snapshot retient la part offerte, pour ne jamais la rendre en argent lors d'un changement d'offre.
            $snapshot = fn ($start, $end, int $money) => json_encode(['gift_minor' => max(0, $this->value($plan->price_minor, $start, $end) - $money)] + (array) $plan);

            if ($last && $last->plan_id === $plan->id) {
                if ($last->end_at) {
                    $from = $s->next || $s->state !== 'EXPIRED' ? CarbonImmutable::parse($last->end_at) : $now;
                    $end = $this->extend($from, $paid + $discount, $plan);
                    DB::table('subscriptions')->where('id', $last->id)->update([
                        'end_at' => $end,
                        'plan_snapshot' => $snapshot($last->start_at, $end, $paid + $this->worth($last)),
                        'external_ref' => $ref,
                        'updated_at' => $now,
                    ]);
                }

                return $last->id;
            }

            if ($this->waits($s, $plan) && $last->end_at) {
                $start = $from = CarbonImmutable::parse($last->end_at);
            } else {
                $start = $now;
                // L'essai restant est offert ; les jours de grâce utilisés sont comptés.
                $from = $s->state === 'TRIAL' || ($s->state === 'GRACE' && $s->sub) ? $s->end : $now;
                $paid += $s->sub && $plan->currency === $s->plan['currency'] ? $this->credit($s) : 0;
                DB::table('subscriptions')->where('org_id', $org)->where('status', 'ACTIVE')->update(['status' => 'ENDED', 'end_at' => $now]);
            }

            $end = $this->extend($from, $paid + $discount, $plan);

            return Store::add('subscriptions', [
                'org_id' => $org,
                'plan_id' => $plan->id,
                'status' => 'ACTIVE',
                'start_at' => $start,
                'end_at' => $end,
                'plan_snapshot' => $snapshot($start, $end, $paid),
                'external_ref' => $ref,
            ]);
        });
    }

    /** Un prix mensuel donne un mois ; un montant partiel donne la part de mois correspondante. Gratuit : sans échéance. */
    private function extend(CarbonImmutable $from, int $paid, object $plan): ?CarbonImmutable
    {
        if ($plan->price_minor <= 0) {
            return null;
        }
        $full = $from->addMonthsNoOverflow(intdiv($paid, $plan->price_minor));
        $month = $full->diffInSeconds($full->addMonthNoOverflow());

        return $full->addSeconds((int) round($month * ($paid % $plan->price_minor) / $plan->price_minor));
    }

    public function checkout(string $org, object $plan, ?string $code = null, string $period = 'month'): array
    {
        $price = $this->price($plan, $period);
        $s = $this->status($org);
        $last = $s->next ?? $s->sub;
        if ($last && $last->plan_id === $plan->id) {
            if (! $last->end_at) {
                Api::fail('conflict', 409);
            }
            $amount = $price;
        } else {
            if ($s->next) {
                Api::fail('plan_scheduled', 409);
            }
            $usage = $this->usage($org);
            if ($usage['members'] > $plan->max_members || $usage['sites'] > $plan->max_sites) {
                Api::fail('plan_too_small', 409);
            }
            $amount = $this->waits($s, $plan) ? $price : max(0, $price - $this->credit($s));
        }
        $promo = null;
        $discount = 0;
        if ($code && $amount > 0) {
            // shortcut: des paiements ouverts en même temps peuvent dépasser max_uses de quelques unités ; réserver les places si cela compte.
            $promo = $this->promo($org, $code, $plan->id, $period);
            $discount = intdiv($amount * $promo->percent, 100);
            $amount -= $discount;
        }
        if ($amount === 0) {
            DB::transaction(function () use ($org, $plan, $period, $code, $promo, $discount) {
                if ($promo) {
                    $this->promo($org, $code, $plan->id, $period); // Revérifié sous verrou : le code est consommé tout de suite.
                    Store::add('payment_intents', [
                        'org_id' => $org, 'plan_id' => $plan->id, 'amount' => 0, 'currency' => $plan->currency, 'plan_snapshot' => json_encode($plan),
                        'status' => 'PAID', 'promo_id' => $promo->id, 'discount' => $discount, 'period' => $period,
                    ]);
                }
                $this->activate($org, $plan, 0, $plan->price_minor > 0 ? ($promo ? 'promo' : 'credit') : null, $discount + $this->saving($plan, $period));
            });

            return ['id' => null, 'status' => 'PAID', 'mode' => 'FREE', 'checkout_url' => null];
        }

        $id = Store::add('payment_intents', [
            'org_id' => $org,
            'plan_id' => $plan->id,
            'amount' => $amount,
            'currency' => $plan->currency,
            'plan_snapshot' => json_encode($plan),
            'promo_id' => $promo?->id,
            'discount' => $discount,
            'period' => $period,
            'status' => 'PENDING',
        ]);
        if (config('flow.demo') && app()->environment('local', 'testing')) {
            DB::table('payment_intents')->where('id', $id)->update(['provider_ref' => 'demo-'.$id]);

            return ['id' => $id, 'status' => 'PENDING', 'mode' => 'DEMO', 'checkout_url' => null];
        }
        $url = config('flow.payment_url');
        $token = config('flow.payment_token');
        if (! $url || ! $token || ! str_starts_with($url, 'https://')) {
            DB::table('payment_intents')->where('id', $id)->update(['status' => 'FAILED']);
            Api::fail('configuration', 503);
        }
        try {
            $result = Http::timeout(15)->withToken($token)->withHeaders(['Idempotency-Key' => $id])->post($url, [
                'reference' => $id,
                'amount' => $amount,
                'currency' => $plan->currency,
            ])->throw()->json();
            if (! is_string($result['provider_ref'] ?? null) || ! str_starts_with($result['checkout_url'] ?? '', 'https://')) {
                throw new \RuntimeException;
            }
            DB::table('payment_intents')->where('id', $id)->update([
                'provider_ref' => $result['provider_ref'],
                'checkout_url' => $result['checkout_url'],
            ]);

            return ['id' => $id, 'status' => 'PENDING', 'mode' => 'LIVE', 'checkout_url' => $result['checkout_url']];
        } catch (\Throwable) {
            DB::table('payment_intents')->where('id', $id)->update(['status' => 'FAILED']);
            Api::fail('payment_failed', 503);
        }
    }
}
