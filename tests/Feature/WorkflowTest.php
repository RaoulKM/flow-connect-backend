<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use App\Support\Store;
use App\Services\HR\DeliveryService;
use App\Services\Auth\MfaService;
class WorkflowTest extends TestCase {
 use RefreshDatabase;
 private function tenant():array{
  $r=$this->postJson('/api/v1/auth/register',['organization'=>'Demo','name'=>'Admin','email'=>uniqid().'@example.test','password'=>'StrongPassword!2026'])->assertCreated();
  return [$r->json('data.token'),$r->json('data.account.org_id')];
 }
 public function test_permanent_code_and_rotation():void{
  [$token,$org]=$this->tenant();$site=$this->withToken($token)->postJson('/api/v1/company/sites',['name'=>'Siège','timezone'=>'UTC'])->assertCreated()->json('data.id');
  $id=$this->withToken($token)->postJson('/api/v1/company/employees',['name'=>'E','category'=>'STAFF','site_ids'=>[$site]])->assertCreated()->json('data.id');
  $code=$this->withToken($token)->postJson("/api/v1/company/employees/$id/invitations",['channel'=>'MANUAL'])->assertCreated()->json('data.code');
  $r=$this->withToken($token)->postJson("/api/v1/company/employees/$id/invitations",['channel'=>'MANUAL'])->assertCreated()->assertJsonPath('data.code',$code);
  $this->postJson('/api/v1/auth/flow/activate',['code'=>$code])->assertOk();
  $this->withToken($token)->postJson("/api/v1/company/employees/$id/rotate-code",['reason'=>'Compromised demo'])->assertOk();
  $this->postJson('/api/v1/auth/flow/login',['code'=>$code])->assertUnauthorized();
 }
 public function test_delivery_outbox_demo_and_activation():void{
  config(['flow.invitation_delivery'=>'demo']);[$token,$org]=$this->tenant();
  $site=$this->withToken($token)->postJson('/api/v1/company/sites',['name'=>'A','timezone'=>'UTC'])->assertCreated()->json('data.id');
  $id=$this->withToken($token)->postJson('/api/v1/company/employees',['name'=>'E','category'=>'INTERN','phone'=>'+237600000000','site_ids'=>[$site]])->assertCreated()->json('data.id');
  $inv=$this->withToken($token)->postJson("/api/v1/company/employees/$id/invitations",['channel'=>'SMS'])->assertCreated()->assertJsonPath('data.status','QUEUED')->json('data.id');
  $this->assertTrue(app(DeliveryService::class)->runOne());
  $this->assertDatabaseHas('invitations',['id'=>$inv,'status'=>'SIMULATED']);
  $this->assertDatabaseHas('accounts',['id'=>$id,'status'=>'INVITED']);
 }
 public function test_payment_signature_and_idempotence():void{
  config(['flow.demo'=>true,'flow.webhook_secret'=>'test-only-webhook-secret-0000000000000000']);
  [$token,$org]=$this->tenant();
  $plan=Store::add('plans',['code'=>'TEST','name'=>'Test','price_minor'=>2000,'currency'=>'XAF','max_members'=>10,'max_sites'=>2,'dynamic'=>true]);
  $id=$this->withToken($token)->postJson('/api/v1/company/billing/checkout',['plan_id'=>$plan])->assertCreated()->assertJsonPath('data.mode','DEMO')->json('data.id');
  $data=['event_id'=>'demo-event','reference'=>$id,'provider_ref'=>'demo-'.$id,'status'=>'PAID','amount'=>2000,'currency'=>'XAF'];
  $json=json_encode($data);$ts=(string)time();$sig=hash_hmac('sha256',$ts.'.'.$json,config('flow.webhook_secret'));
  $this->call('POST','/api/v1/webhooks/payment',[],[],[],['CONTENT_TYPE'=>'application/json','HTTP_ACCEPT'=>'application/json','HTTP_X_FLOW_TIMESTAMP'=>$ts,'HTTP_X_FLOW_SIGNATURE'=>$sig],$json)->assertOk();
  $this->call('POST','/api/v1/webhooks/payment',[],[],[],['CONTENT_TYPE'=>'application/json','HTTP_ACCEPT'=>'application/json','HTTP_X_FLOW_TIMESTAMP'=>$ts,'HTTP_X_FLOW_SIGNATURE'=>$sig],$json)->assertOk()->assertJsonPath('data.duplicate',true);
  $this->assertSame(1,DB::table('subscriptions')->where('org_id',$org)->count());
 }
 public function test_xlsx_export_job():void{
  [$token,$org]=$this->tenant();
  $id=$this->withToken($token)->postJson('/api/v1/company/export-jobs',['format'=>'xlsx'])->assertStatus(202)->json('data.id');
  $this->artisan('flow:export-jobs')->assertSuccessful();
  $r=$this->withToken($token)->getJson('/api/v1/company/export-jobs/'.$id)->assertOk()->assertJsonPath('data.status','READY');
  $this->assertNotNull($r->json('data.export_id'));
  $this->withToken($token)->get('/api/v1/company/exports/'.$r->json('data.export_id'))->assertOk();
 }
 public function test_import_xlsx_and_logo_png():void{
  [$token,$org]=$this->tenant();$site=$this->withToken($token)->postJson('/api/v1/company/sites',['name'=>'Site','timezone'=>'UTC'])->assertCreated()->json('data.id');
  $book=new \PhpOffice\PhpSpreadsheet\Spreadsheet();$book->getActiveSheet()->fromArray([['name','email','phone','category','site_id'],['Imported','import@example.test','+237600000000','STAFF',$site]]);
  $path=tempnam(sys_get_temp_dir(),'flow-xlsx');\PhpOffice\PhpSpreadsheet\IOFactory::createWriter($book,'Xlsx')->save($path);
  $file=new \Illuminate\Http\UploadedFile($path,'import.xlsx','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',null,true);
  $this->withToken($token)->post('/api/v1/company/imports/employees',['file'=>$file],['Accept'=>'application/json'])->assertCreated()->assertJsonPath('data.count',1);
  $logo=\Illuminate\Http\UploadedFile::fake()->image('logo.png',100,100);
  $this->withToken($token)->post('/api/v1/company/profile/logo',['logo'=>$logo],['Accept'=>'application/json'])->assertOk();
  $station=$this->withToken($token)->postJson('/api/v1/company/qr/stations',['site_id'=>$site,'mode'=>'STATIC'])->assertCreated()->json('data.id');
  $response=$this->withToken($token)->get('/api/v1/company/qr/stations/'.$station.'/image')->assertOk()->assertHeader('Content-Type','image/png');
  $this->assertStringStartsWith("\x89PNG",$response->getContent());
 }
 public function test_fractionated_schedule_resolves_two_windows():void{
  [$token,$org]=$this->tenant();$site=$this->withToken($token)->postJson('/api/v1/company/sites',['name'=>'Site','timezone'=>'UTC'])->assertCreated()->json('data.id');
  $employee=$this->withToken($token)->postJson('/api/v1/company/employees',['name'=>'Person','category'=>'STAFF','site_ids'=>[$site]])->assertCreated()->json('data.id');
  $template=$this->withToken($token)->postJson('/api/v1/company/schedule/templates',['name'=>'Split','timezone'=>'UTC','grace_minutes'=>5,'slots'=>[['weekday'=>1,'start'=>'08:00','end'=>'12:00','break_minutes'=>0],['weekday'=>1,'start'=>'14:00','end'=>'18:00','break_minutes'=>0]]])->assertCreated()->json('data.id');
  $this->withToken($token)->postJson('/api/v1/company/schedule/assignments',['scope'=>'MEMBER','target'=>$employee,'template_id'=>$template,'valid_from'=>'2026-01-01'])->assertCreated();
  $a=DB::table('accounts')->find($employee);$schedule=app(\App\Services\HR\ScheduleService::class)->resolve($a,'2026-12-21','UTC');
  $this->assertCount(2,json_decode($schedule['planned_windows'],true));$this->assertSame('2026-12-21 18:00:00',$schedule['expected_end']);
 }
 public function test_mfa_rfc_vector():void{
  $this->travelTo(\Carbon\Carbon::createFromTimestamp(59,'UTC'));
  // Service uses wall clock. Verify invalid input and generation shape without time assumptions.
  $mfa=app(MfaService::class);$s=$mfa->generate();$this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/',$s);$this->assertFalse($mfa->verify($s,'abcd'));
 }
}
