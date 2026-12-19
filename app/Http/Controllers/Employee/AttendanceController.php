<?php
namespace App\Http\Controllers\Employee;
use App\Support\{Api,Store};
use App\Services\Terminal\QrService;
use App\Services\HR\ScheduleService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\CarbonImmutable as C;
class AttendanceController {
 public function scan(Request $r,QrService $qr,ScheduleService $schedule){
  $v=$r->validate(['payload'=>'required|string|max:500','kind'=>'required|in:IN,OUT','idempotency_key'=>'required|uuid']);
  $a=Store::actor($r);
  $data=DB::transaction(function()use($r,$a,$v,$qr,$schedule){
   $a=DB::table('accounts')->where('id',$a->id)->lockForUpdate()->first();if($a->status!=='ACTIVE')Api::fail('forbidden',403);
   $old=Store::scoped($r,'attendance_events')->where('account_id',$a->id)->where('idempotency_key',$v['idempotency_key'])->first();if($old){if($old->kind!==$v['kind'])Api::fail('conflict',409);return $old;}
   $s=$qr->verify($v['payload']);if($s->org_id!==$a->org_id)Api::fail('qr_invalid');
   $site=Store::get($r,'sites',$s->site_id);
   if($site->status!=='ACTIVE'||!Store::scoped($r,'member_sites')->where('account_id',$a->id)->where('site_id',$site->id)->exists())Api::fail('site_denied',403);
   $now=C::now('UTC');$date=$now->setTimezone($site->timezone)->toDateString();
   $open=Store::scoped($r,'attendance_days')->where('account_id',$a->id)->whereNotNull('first_in')->whereNull('last_out')->latest()->first();
   if($v['kind']==='IN'&&$open)Api::fail('already_in',409);
   if($v['kind']==='OUT'&&(!$open||$open->site_id!==$site->id))Api::fail('not_in',409);
   if($v['kind']==='OUT'){
    if(C::parse($open->first_in,'UTC')->diffInSeconds($now)<10)Api::fail('duplicate_scan',409);
    $events=Store::scoped($r,'attendance_events')->where('day_id',$open->id)->orderBy('occurred_at')->get();$start=null;$gross=0;foreach($events as $event){if($event->kind==='IN')$start=C::parse($event->occurred_at,'UTC');elseif($start){$gross+=(int)$start->diffInMinutes(C::parse($event->occurred_at,'UTC'));$start=null;}}if($start)$gross+=(int)$start->diffInMinutes($now);$mins=max(0,$gross-$open->break_minutes);
    $day=$open->id;DB::table('attendance_days')->where('id',$day)->update(['last_out'=>$now,'net_minutes'=>$mins,'status'=>'COMPLETED','updated_at'=>now()]);
   }else{
    $previous=Store::scoped($r,'attendance_days')->where('account_id',$a->id)->where('work_date',$date)->first();
    if($previous&&$previous->status==='COMPLETED'&&$previous->site_id===$site->id&&$previous->planned_windows&&count(json_decode($previous->planned_windows,true))>1){$day=$previous->id;DB::table('attendance_days')->where('id',$day)->update(['last_out'=>null,'status'=>'PRESENT']);}elseif($previous)Api::fail('already_in',409);else{
    $window=$schedule->resolve($a,$date,$site->timezone)??[];
    $late=isset($window['expected_start'])?max(0,(int)C::parse($window['expected_start'],'UTC')->diffInMinutes($now,false)):0;
    $day=Store::add('attendance_days',['org_id'=>$a->org_id,'account_id'=>$a->id,'site_id'=>$site->id,'work_date'=>$date,'first_in'=>$now,'late_minutes'=>$late,'status'=>$late>($window['grace_minutes']??0)?'LATE':'PRESENT']+$window);}
   }
   $id=Store::add('attendance_events',['org_id'=>$a->org_id,'account_id'=>$a->id,'site_id'=>$site->id,'station_id'=>$s->id,'day_id'=>$day,'kind'=>$v['kind'],'occurred_at'=>$now,'idempotency_key'=>$v['idempotency_key']]);Store::event($a->org_id,'scan_accepted',$a->id);Store::notify($a->org_id,$a->id,$v['kind']==='IN'?'check_in':'check_out');return Store::get($r,'attendance_events',$id);
  });return Api::ok($data,'scan');
 }
 public function history(Request $r){return Api::ok(Store::page(Store::scoped($r,'attendance_days')->where('account_id',Store::actor($r)->id)));}
 public function schedule(Request $r,ScheduleService $s){$a=Store::actor($r);$tz=DB::table('organizations')->where('id',$a->org_id)->value('timezone');$date=$r->validate(['date'=>'sometimes|date_format:Y-m-d'])['date']??now($tz)->toDateString();return Api::ok(['date'=>$date,'schedule'=>$s->resolve($a,$date,$tz)]);}
 public function statistics(Request $r){$q=Store::scoped($r,'attendance_days')->where('account_id',Store::actor($r)->id);return Api::ok(['days'=>(clone $q)->count(),'net_minutes'=>(clone $q)->sum('net_minutes'),'late_days'=>(clone $q)->whereColumn('late_minutes','>','grace_minutes')->count()]);}
 public function correction(Request $r){$v=$r->validate(['day_id'=>'required|uuid','reason'=>'required|string|max:500','first_in'=>'required|date','last_out'=>'required|date|after:first_in']);$day=Store::get($r,'attendance_days',$v['day_id']);if($day->account_id!==Store::actor($r)->id)Api::fail('not_found',404);$id=Store::add('corrections',['org_id'=>Store::org($r),'account_id'=>$day->account_id,'day_id'=>$day->id,'reason'=>$v['reason'],'changes'=>json_encode(['first_in'=>$v['first_in'],'last_out'=>$v['last_out']])]);return Api::ok(['id'=>$id],'created',201);}
 public function notifications(Request $r){$p=Store::page(Store::scoped($r,'notifications')->where('account_id',Store::actor($r)->id));$p->getCollection()->transform(function($n){$n->message=__('messages.'.$n->key);return $n;});return Api::ok($p);}
 public function read(Request $r,string $id){$n=Store::get($r,'notifications',$id);if($n->account_id!==Store::actor($r)->id)Api::fail('not_found',404);DB::table('notifications')->where('id',$id)->update(['read_at'=>now()]);return Api::ok();}
}
