<?php

namespace App\Http\Controllers\PublicSite;

use App\Support\Api;
use App\Support\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SupportController
{
    private function ticket(Request $r, string $id): object
    {
        $a = Store::actor($r);
        $q = $a->role === 'SUPER_ADMIN' ? DB::table('support_tickets') : Store::scoped($r, 'support_tickets');
        if ($a->role === 'EMPLOYEE') {
            $q->where('account_id', $a->id);
        }

        return $q->find($id) ?? Api::fail('not_found', 404);
    }

    public function tickets(Request $r)
    {
        $q = Store::scoped($r, 'support_tickets');
        if (Store::actor($r)->role === 'EMPLOYEE') {
            $q->where('account_id', Store::actor($r)->id);
        }

        return Api::ok(Store::withAuthors(Store::page($q)));
    }

    public function replies(Request $r, string $id)
    {
        $t = $this->ticket($r, $id);

        return Api::ok(Store::withAuthors(Store::page(DB::table('ticket_replies')->where('org_id', $t->org_id)->where('ticket_id', $id))));
    }

    public function reply(Request $r, string $id)
    {
        $t = $this->ticket($r, $id);
        if ($t->status === 'CLOSED') {
            Api::fail('conflict', 409);
        }$v = $r->validate(['message' => 'required|string|max:2000']);
        $reply = Store::add('ticket_replies', [
            'org_id' => $t->org_id,
            'ticket_id' => $id,
            'account_id' => Store::actor($r)->id,
        ] + $v);

        return Api::ok(['id' => $reply], 'created', 201);
    }
}
