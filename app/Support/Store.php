<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Store
{
    public static function add(string $table, array $data): string
    {
        $id = (string) Str::uuid();
        DB::table($table)->insert(['id' => $id] + $data + ['created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    public static function org(Request $r): string
    {
        return $r->attributes->get('actor')->org_id ?? Api::fail('forbidden', 403);
    }

    public static function actor(Request $r): object
    {
        return $r->attributes->get('actor');
    }

    public static function scoped(Request $r, string $table)
    {
        return DB::table($table)->where('org_id', self::org($r));
    }

    public static function get(Request $r, string $table, string $id): object
    {
        return self::scoped($r, $table)->where('id', $id)->first() ?? Api::fail('not_found', 404);
    }

    public static function page($query)
    {
        return $query->orderBy('created_at', 'desc')->orderBy('id')->paginate(50);
    }

    /** Ajoute author_name à chaque ligne ; null pour l'équipe de la plateforme, dont le nom ne sort pas. */
    public static function withAuthors($page)
    {
        $names = DB::table('accounts')->whereNotNull('org_id')->whereIn('id', $page->pluck('account_id')->unique())->pluck('name', 'id');
        $page->getCollection()->each(fn ($row) => $row->author_name = $names[$row->account_id] ?? null);

        return $page;
    }

    public static function digest(string $secret): string
    {
        $key = config('flow.hmac_key');
        if (! is_string($key) || strlen($key) < 32) {
            Api::fail('configuration', 503);
        }

        return hash_hmac('sha256', $secret, $key);
    }

    public static function secret(): string
    {
        return bin2hex(random_bytes(24));
    }

    public static function audit(Request $r, string $action, string $entity, ?string $id = null): void
    {
        $a = self::actor($r);
        self::add('audit_logs', [
            'org_id' => $a->org_id ?? null,
            'actor_id' => $a->id ?? null,
            'action' => $action,
            'entity' => $entity,
            'entity_id' => $id,
        ]);
    }

    public static function identity(?string $email): ?string
    {
        if (! $email) {
            return null;
        } $email = strtolower(trim($email));
        $id = (string) Str::uuid();
        DB::table('identities')->insertOrIgnore(['id' => $id, 'email' => $email, 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('identities')->where('email', $email)->value('id');
    }

    /** Renvoie 1 si la notification est créée. Un même $ref n'est créé qu'une fois par compte. */
    public static function notify(string $org, string $account, string $key, array $params = [], ?string $ref = null): int
    {
        if (! DB::table('organizations')->where('id', $org)->value('notifications_enabled')) {
            return 0;
        }

        return DB::table('notifications')->insertOrIgnore([
            'id' => (string) Str::uuid(),
            'org_id' => $org,
            'account_id' => $account,
            'key' => $key,
            'params' => $params ? json_encode($params) : null,
            'ref' => $ref,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public static function event(?string $org, string $name, ?string $member = null): void
    {
        self::add('product_events', [
            'org_id' => $org,
            'event_name' => $name,
            'subject_hash' => $member ? self::digest($member) : null,
        ]);
    }
}
