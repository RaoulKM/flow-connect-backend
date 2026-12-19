<?php
namespace App\Http\Controllers\Company;
use App\Services\Company\BillingService;
use App\Support\{Api,Store};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class BillingController {
 public function checkout(Request $r,BillingService $b){$v=$r->validate(['plan_id'=>'required|uuid']);$p=DB::table('plans')->where('active',true)->find($v['plan_id'])??Api::fail('not_found',404);return Api::ok($b->checkout(Store::org($r),$p),'created',201);}
 public function payments(Request $r){return Api::ok(Store::page(Store::scoped($r,'payment_intents')->select('id','plan_id','status','amount','currency','checkout_url','created_at')));}
 public function cancel(Request $r){$sub=Store::scoped($r,'subscriptions')->where('status','ACTIVE')->latest()->first()??Api::fail('not_found',404);if(!$sub->end_at)DB::table('subscriptions')->where('id',$sub->id)->update(['end_at'=>now()->addMonth()]);Store::audit($r,'cancel_renewal','subscriptions',$sub->id);return Api::ok(['renewal'=>false,'end_at'=>$sub->end_at??now()->addMonth()]);}
}
