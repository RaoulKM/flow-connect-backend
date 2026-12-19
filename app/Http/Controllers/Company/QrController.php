<?php
namespace App\Http\Controllers\Company;
use App\Support\{Api,Store};
use App\Services\Terminal\QrService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Crypt};
class QrController {
 public function __construct(private QrService $qr){}
 public function index(Request $r){return Api::ok(Store::page(Store::scoped($r,'qr_stations')->select('id','site_id','mode','status','created_at')));}
 public function create(Request $r){$v=$r->validate(['site_id'=>'required|uuid','mode'=>'required|in:STATIC,DYNAMIC']);Store::get($r,'sites',$v['site_id']);$sub=Store::scoped($r,'subscriptions')->where('status','ACTIVE')->latest()->first();if($v['mode']==='DYNAMIC'&&$sub&&!json_decode($sub->plan_snapshot,true)['dynamic'])Api::fail('limit',409);$token=Store::secret();$id=Store::add('qr_stations',['org_id'=>Store::org($r),'device_digest'=>Store::digest($token),'secret_seed'=>Crypt::encryptString(Store::secret())]+$v);Store::event(Store::org($r),'qr_configured');return Api::ok(['id'=>$id,'terminal_token'=>$token],'created',201)->header('Cache-Control','no-store');}
 public function update(Request $r,string $id){Store::get($r,'qr_stations',$id);$v=$r->validate(['mode'=>'sometimes|in:STATIC,DYNAMIC','status'=>'sometimes|in:ACTIVE,DISABLED']);if(($v['mode']??null)==='DYNAMIC')app(\App\Services\Company\BillingService::class)->entitled(Store::org($r),'dynamic');Store::scoped($r,'qr_stations')->where('id',$id)->update($v+['secret_seed'=>Crypt::encryptString(Store::secret()),'updated_at'=>now()]);return Api::ok(null,'updated');}
 public function current(Request $r,string $id){$s=Store::get($r,'qr_stations',$id);if($s->status!=='ACTIVE')Api::fail('qr_invalid');return Api::ok(['payload'=>$this->qr->payload($s),'mode'=>$s->mode,'expires_in'=>$s->mode==='DYNAMIC'?30-time()%30:null])->header('Cache-Control','no-store');}
 public function image(Request $r,string $id){$s=Store::get($r,'qr_stations',$id);if($s->status!=='ACTIVE')Api::fail('qr_invalid');return response($this->qr->png($s),200,['Content-Type'=>'image/png','Cache-Control'=>'no-store']);}
}
