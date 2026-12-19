<?php
namespace App\Http\Controllers\HR;
use App\Support\{Api,Store};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Storage};
use PhpOffice\PhpSpreadsheet\{Spreadsheet,IOFactory};
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use Carbon\CarbonImmutable as C;
class ReportController {
 private function filtered(Request $r){$v=$r->validate(['from'=>'sometimes|date_format:Y-m-d','to'=>'sometimes|date_format:Y-m-d','account_id'=>'sometimes|uuid','site_id'=>'sometimes|uuid']);$q=Store::scoped($r,'attendance_days');foreach(['account_id','site_id'] as $k)if(isset($v[$k]))$q->where($k,$v[$k]);if(isset($v['from']))$q->where('work_date','>=',$v['from']);if(isset($v['to']))$q->where('work_date','<=',$v['to']);return $q;}
 public function index(Request $r){return Api::ok(Store::page($this->filtered($r)));}
 public function events(Request $r){return Api::ok(Store::page(Store::scoped($r,'attendance_events')));}
 public function corrections(Request $r){return Api::ok(Store::page(Store::scoped($r,'corrections')));}
 public function decision(Request $r,string $id){$v=$r->validate(['status'=>'required|in:APPROVED,REJECTED','reason'=>'required|string|max:500']);DB::transaction(function()use($r,$v,$id){$c=Store::scoped($r,'corrections')->where('id',$id)->lockForUpdate()->first()??Api::fail('not_found',404);if($c->status!=='PENDING')Api::fail('conflict',409);$day=Store::get($r,'attendance_days',$c->day_id);if($v['status']==='APPROVED'){$changes=json_decode($c->changes,true);$in=C::parse($changes['first_in'])->utc();$out=C::parse($changes['last_out'])->utc();$patch=['first_in'=>$in->format('Y-m-d H:i:s'),'last_out'=>$out->format('Y-m-d H:i:s'),'net_minutes'=>max(0,(int)$in->diffInMinutes($out)-$day->break_minutes),'late_minutes'=>$day->expected_start?max(0,(int)C::parse($day->expected_start,'UTC')->diffInMinutes($in,false)):0,'status'=>'CORRECTED'];Store::add('attendance_adjustments',['org_id'=>Store::org($r),'day_id'=>$day->id,'correction_id'=>$id,'actor_id'=>Store::actor($r)->id,'before'=>json_encode($day),'after'=>json_encode($patch)]);Store::scoped($r,'attendance_days')->where('id',$day->id)->update($patch);}Store::scoped($r,'corrections')->where('id',$id)->update(['status'=>$v['status'],'decision_reason'=>$v['reason'],'reviewer_id'=>Store::actor($r)->id]);Store::notify(Store::org($r),$c->account_id,$v['status']==='APPROVED'?'correction_approved':'correction_rejected');Store::audit($r,'correction_decision','corrections',$id);});return Api::ok();}
 private function safe($value):string {$s=(string)$value;return preg_match('/^[=+@\-\t\r]/',$s)?"'".$s:$s;}
 public function export(Request $r){
  app(\App\Services\Company\BillingService::class)->entitled(Store::org($r),'exports');$format=$r->validate(['format'=>'required|in:csv,xlsx,pdf'])['format'];
  $rows=$this->filtered($r)->orderBy('work_date')->limit(10001)->get();if($rows->count()>10000)Api::fail('limit',422);
  $keys=['work_date','account_id','site_id','first_in','last_out','late_minutes','net_minutes','status'];
  $matrix=[$keys];foreach($rows as $row)$matrix[]=array_map(fn($key)=>$this->safe($row->$key),$keys);
  $path='exports/'.Store::org($r).'/'.Store::secret().'.'.$format;$disk=Storage::disk('local');$disk->makeDirectory(dirname($path));$full=$disk->path($path);
  if($format==='csv'){$handle=fopen($full,'wb');fwrite($handle,"\xEF\xBB\xBF");foreach($matrix as $line)fputcsv($handle,$line,',','"','');fclose($handle);}
  elseif($format==='xlsx'){$sheet=new Spreadsheet();foreach($matrix as $ri=>$line)foreach($line as $ci=>$cell)$sheet->getActiveSheet()->setCellValueExplicit([$ci+1,$ri+1],$cell,DataType::TYPE_STRING);IOFactory::createWriter($sheet,'Xlsx')->save($full);}
  else{$html='<h1>Flow Connect</h1><table border="1" cellspacing="0" cellpadding="4">';foreach($matrix as $line){$html.='<tr>';foreach($line as $cell)$html.='<td>'.htmlspecialchars($cell,ENT_QUOTES,'UTF-8').'</td>';$html.='</tr>';}$pdf=new \Dompdf\Dompdf();$pdf->loadHtml($html.'</table>');$pdf->setPaper('A4','landscape');$pdf->render();$disk->put($path,$pdf->output());}
  $id=Store::add('exports',['org_id'=>Store::org($r),'account_id'=>Store::actor($r)->id,'format'=>$format,'path'=>$path,'expires_at'=>now()->addDay()]);Store::event(Store::org($r),'report_exported');return Api::ok(['id'=>$id,'download_url'=>url('api/v1/company/exports/'.$id)],'created',201);
 }
 public function download(Request $r,string $id){$x=Store::get($r,'exports',$id);if($x->account_id!==Store::actor($r)->id||C::parse($x->expires_at)->isPast())Api::fail('not_found',404);return Storage::disk('local')->download($x->path,'flow-attendance.'.$x->format);}
 public function template(Request $r){$sheet=new Spreadsheet();$sheet->getActiveSheet()->fromArray([['name','email','phone','category','site_id']]);$path=tempnam(sys_get_temp_dir(),'flow-');IOFactory::createWriter($sheet,'Xlsx')->save($path);return response()->download($path,'flow-employees-template.xlsx')->deleteFileAfterSend(true);}
 public function import(Request $r,EmployeeController $employees){
  app(\App\Services\Company\BillingService::class)->entitled(Store::org($r),'imports');$r->validate(['file'=>'required|file|mimes:csv,txt,xlsx|max:2048']);$file=$r->file('file');$ext=strtolower($file->getClientOriginalExtension());
  if(!in_array($ext,['csv','xlsx']))Api::fail('invalid_file');
  try{$reader=IOFactory::createReader($ext==='csv'?'Csv':'Xlsx');$reader->setReadDataOnly(true);$data=$reader->load($file->getRealPath())->getActiveSheet()->toArray(null,false,false,false);}catch(\Throwable){Api::fail('invalid_file');}
  if(count($data)>501||count($data)<2||array_map(fn($x)=>trim((string)$x),array_slice(array_shift($data),0,5))!==['name','email','phone','category','site_id'])Api::fail('invalid_file');
  $records=DB::transaction(function()use($data,$r,$employees){$ids=[];foreach($data as $row){if(!array_filter($row))continue;$row=array_pad($row,5,null);$v=validator(['name'=>$row[0],'email'=>$row[1]?:null,'phone'=>$row[2]?(string)$row[2]:null,'category'=>$row[3],'site_ids'=>[$row[4]]],['name'=>'required|string|max:150','email'=>'nullable|email','phone'=>'nullable|string|max:30','category'=>'required|in:STAFF,INTERN','site_ids.*'=>'required|uuid'])->validate();$ids[]=$employees->createMember($r,$v)['id'];}return $ids;});return Api::ok(['count'=>count($records),'ids'=>$records],'created',201);
 }
}
