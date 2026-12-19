<?php
namespace App\Services\Terminal;
use App\Services\Company\BillingService;
use App\Support\{Api,Store};
use Illuminate\Support\Facades\{DB,Crypt};
class QrService {
 public function payload(object $s):string {
  if($s->mode==='DYNAMIC')app(BillingService::class)->entitled($s->org_id,'dynamic');
  $epoch=$s->mode==='DYNAMIC'?intdiv(time(),30):0;
  return 'FCQR.'.$s->id.'.'.$epoch.'.'.hash_hmac('sha256',$s->id.'.'.$epoch,Crypt::decryptString($s->secret_seed));
 }
 public function verify(string $payload):object {
  $parts=explode('.',$payload);
  if(count($parts)!==4||$parts[0]!=='FCQR'||!\Illuminate\Support\Str::isUuid($parts[1]))Api::fail('qr_invalid');
  $s=DB::table('qr_stations')->where('id',$parts[1])->where('status','ACTIVE')->first();
  if(!$s||!hash_equals($this->payload($s),$payload))Api::fail('qr_invalid');
  return $s;
 }
 public function png(object $s):string {
  $qr=\Endroid\QrCode\QrCode::create($this->payload($s))->setSize(600)->setMargin(25)->setErrorCorrectionLevel(\Endroid\QrCode\ErrorCorrectionLevel::High);
  $logo=null;$path=DB::table('organizations')->where('id',$s->org_id)->value('logo_path');
  if($path){
   $bytes=\Illuminate\Support\Facades\Storage::disk('local')->get($path);$im=imagecreatefromstring($bytes);
   if($im){$canvas=imagecreatetruecolor(160,160);imagealphablending($canvas,false);imagesavealpha($canvas,true);$clear=imagecolorallocatealpha($canvas,255,255,255,127);imagefill($canvas,0,0,$clear);imagealphablending($canvas,true);imagefilledellipse($canvas,80,80,154,154,imagecolorallocate($canvas,255,255,255));$scale=min(100/imagesx($im),100/imagesy($im));$w=(int)(imagesx($im)*$scale);$h=(int)(imagesy($im)*$scale);imagecopyresampled($canvas,$im,(160-$w)/2,(160-$h)/2,0,0,$w,$h,imagesx($im),imagesy($im));ob_start();imagepng($canvas);$logoBytes=ob_get_clean();$logo=\Endroid\QrCode\Logo\Logo::create('data:image/png;base64,'.base64_encode($logoBytes))->setResizeToWidth(112);}
  }
  return (new \Endroid\QrCode\Writer\PngWriter())->write($qr,$logo)->getString();
 }
}
