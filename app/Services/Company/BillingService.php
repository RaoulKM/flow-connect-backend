<?php
namespace App\Services\Company;
use App\Support\{Api,Store};
use Illuminate\Support\Facades\{DB,Http};
class BillingService {
 public function active(string $org):?object {return DB::table('subscriptions')->where('org_id',$org)->where('status','ACTIVE')->where(fn($q)=>$q->whereNull('end_at')->orWhere('end_at','>',now()))->latest()->first();}
 public function entitled(string $org,string $feature):void {$sub=$this->active($org);if(!$sub)return;$p=json_decode($sub->plan_snapshot,true);$features=is_string($p['features']??null)?json_decode($p['features'],true):($p['features']??[]);if($feature==='dynamic'&&!$p['dynamic']||isset($features[$feature])&&!$features[$feature])Api::fail('limit',403);}
 public function limit(string $org,string $resource):void {$sub=$this->active($org);if(!$sub)return;$p=json_decode($sub->plan_snapshot,true);$q=DB::table($resource==='members'?'accounts':'sites')->where('org_id',$org)->where('status','!=','ARCHIVED');if($resource==='members')$q->where('role','EMPLOYEE');if($q->count()>=$p['max_'.$resource])Api::fail('limit',409);}
 public function activate(string $org,object $plan,?string $ref=null):string {return DB::transaction(function()use($org,$plan,$ref){DB::table('organizations')->where('id',$org)->lockForUpdate()->first();DB::table('subscriptions')->where('org_id',$org)->where('status','ACTIVE')->update(['status'=>'ENDED','end_at'=>now()]);return Store::add('subscriptions',['org_id'=>$org,'plan_id'=>$plan->id,'status'=>'ACTIVE','start_at'=>now(),'end_at'=>now()->addMonth(),'plan_snapshot'=>json_encode($plan),'external_ref'=>$ref]);});}
 public function checkout(string $org,object $plan):array {
  $id=Store::add('payment_intents',['org_id'=>$org,'plan_id'=>$plan->id,'amount'=>$plan->price_minor,'currency'=>$plan->currency,'plan_snapshot'=>json_encode($plan),'status'=>'PENDING']);
  if(config('flow.demo')&&app()->environment('local','testing')){DB::table('payment_intents')->where('id',$id)->update(['provider_ref'=>'demo-'.$id]);return ['id'=>$id,'status'=>'PENDING','mode'=>'DEMO','checkout_url'=>null];}
  $url=config('flow.payment_url');$token=config('flow.payment_token');if(!$url||!$token||!str_starts_with($url,'https://')){DB::table('payment_intents')->where('id',$id)->update(['status'=>'FAILED']);Api::fail('configuration',503);}
  try{$result=Http::timeout(15)->withToken($token)->withHeaders(['Idempotency-Key'=>$id])->post($url,['reference'=>$id,'amount'=>$plan->price_minor,'currency'=>$plan->currency])->throw()->json();if(!is_string($result['provider_ref']??null)||!str_starts_with($result['checkout_url']??'','https://'))throw new \RuntimeException();DB::table('payment_intents')->where('id',$id)->update(['provider_ref'=>$result['provider_ref'],'checkout_url'=>$result['checkout_url']]);return ['id'=>$id,'status'=>'PENDING','mode'=>'LIVE','checkout_url'=>$result['checkout_url']];}
  catch(\Throwable){DB::table('payment_intents')->where('id',$id)->update(['status'=>'FAILED']);Api::fail('payment_failed',503);}
 }
}
