<?php

namespace App\Http\Controllers\Employee;

use App\Support\Api;
use App\Support\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NotificationController
{
    public function index(Request $r)
    {
        $page = Store::page(Store::scoped($r, 'notifications')->where('account_id', Store::actor($r)->id));
        $page->getCollection()->transform(function ($n) {
            $n->message = __('messages.'.$n->key, json_decode($n->params ?? '[]', true));
            unset($n->params, $n->ref);

            return $n;
        });

        return Api::ok($page);
    }

    public function read(Request $r, string $id)
    {
        $notification = Store::get($r, 'notifications', $id);
        if ($notification->account_id !== Store::actor($r)->id) {
            Api::fail('not_found', 404);
        }
        DB::table('notifications')->where('id', $id)->update(['read_at' => now()]);

        return Api::ok();
    }
}
