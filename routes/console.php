<?php
use Illuminate\Support\Facades\{Artisan,DB,Storage};
use App\Support\Store;
use App\Services\HR\ScheduleService;
use Carbon\CarbonImmutable as C;
Artisan::command('flow:close-day {date}',function(ScheduleService $schedule){
 $date=$this->argument('date');
 if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)||!checkdate((int)substr($date,5,2),(int)substr($date,8,2),(int)substr($date,0,4)))return 1;
 $count=0;
 DB::table('accounts')->where('role','EMPLOYEE')->where('status','ACTIVE')->orderBy('id')->chunk(100,function($accounts)use($schedule,$date,&$count){
  foreach($accounts as $a){DB::transaction(function()use($a,$schedule,$date,&$count){
   DB::table('accounts')->where('id',$a->id)->lockForUpdate()->first();
   $site=DB::table('member_sites')->join('sites','sites.id','=','member_sites.site_id')->where('member_sites.account_id',$a->id)->where('member_sites.org_id',$a->org_id)->where('sites.status','ACTIVE')->orderBy('sites.id')->select('sites.*')->first();
   if(!$site)return;
   $w=$schedule->resolve($a,$date,$site->timezone);
   if(!$w||C::parse($w['expected_end'],'UTC')->isFuture())return;
   $day=DB::table('attendance_days')->where('account_id',$a->id)->where('work_date',$date)->first();
   if(!$day){Store::add('attendance_days',['org_id'=>$a->org_id,'site_id'=>$site->id,'account_id'=>$a->id,'work_date'=>$date,'status'=>'ABSENT']+$w);$count++;}
   elseif($day->first_in&&!$day->last_out){DB::table('attendance_days')->where('id',$day->id)->update(['status'=>'INCOMPLETE']);}
  });}
 });
 $this->info("Closed: $count");return 0;
})->purpose('Close scheduled attendance days after their planned end');
Artisan::command('flow:purge-exports',function(){
 DB::table('exports')->where('expires_at','<',now())->orderBy('id')->chunk(100,function($rows){foreach($rows as $row){Storage::disk('local')->delete($row->path);DB::table('export_jobs')->where('export_id',$row->id)->update(['export_id'=>null,'status'=>'EXPIRED']);DB::table('exports')->where('id',$row->id)->delete();}});
})->purpose('Remove expired private export files');
Artisan::command('flow:create-admin {email}',function(){
 $email=strtolower($this->argument('email'));$password=$this->secret('Password (min 12 characters)');
 if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen((string)$password)<12){$this->error('Invalid input');return 1;}
 Store::add('accounts',['role'=>'SUPER_ADMIN','name'=>'Platform administrator','email'=>$email,'password'=>Illuminate\Support\Facades\Hash::make($password),'status'=>'ACTIVE']);
 $this->info('Administrator created');return 0;
})->purpose('Provision a platform administrator locally');

Artisan::command('flow:deliver {--limit=30}',function(\App\Services\HR\DeliveryService $delivery){$n=0;while($n<min(100,(int)$this->option('limit'))&&$delivery->runOne())$n++;$this->info("Jobs processed: $n");});
\Illuminate\Support\Facades\Schedule::command('flow:deliver')->everyMinute()->withoutOverlapping();
\Illuminate\Support\Facades\Schedule::command('flow:purge-exports')->hourly()->withoutOverlapping();
\Illuminate\Support\Facades\Schedule::call(function(){foreach([1,2] as $days)\Illuminate\Support\Facades\Artisan::call('flow:close-day',['date'=>now()->subDays($days)->toDateString()]);})->dailyAt('04:00')->name('flow-close-days')->withoutOverlapping();
Artisan::command('flow:export-jobs {--limit=10}',function(){
 for($i=0;$i<min(20,(int)$this->option('limit'));$i++){
  $j=DB::transaction(function(){ $j=DB::table('export_jobs')->where('status','PENDING')->orderBy('created_at')->lockForUpdate()->first();if($j)DB::table('export_jobs')->where('id',$j->id)->update(['status'=>'RUNNING','updated_at'=>now(),'attempts'=>$j->attempts+1]);return $j;});if(!$j)break;
  try{$a=DB::table('accounts')->where('org_id',$j->org_id)->where('status','ACTIVE')->find($j->account_id);if(!$a||!in_array($a->role,['HR','COMPANY_ADMIN']))throw new RuntimeException();
   $r=Illuminate\Http\Request::create('/api/v1/company/exports','POST',json_decode($j->filters,true));$r->attributes->set('actor',$a);app(App\Services\HR\PermissionService::class)->check($r,$a);
   $result=app(App\Http\Controllers\HR\ReportController::class)->export($r)->getData(true);DB::table('export_jobs')->where('id',$j->id)->update(['status'=>'READY','export_id'=>$result['data']['id'],'updated_at'=>now()]);
  }catch(Throwable){DB::table('export_jobs')->where('id',$j->id)->update(['status'=>'FAILED','updated_at'=>now()]);}
 }
});
\Illuminate\Support\Facades\Schedule::command('flow:export-jobs')->everyMinute()->withoutOverlapping();
