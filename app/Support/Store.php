<?php
namespace App\Support;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
class Store {
 public static function add(string $table,array $data):string {
   $id=(string)Str::uuid(); DB::table($table)->insert(['id'=>$id]+$data+['created_at'=>now(),'updated_at'=>now()]); return $id;
 }
 public static function org(Request $r):string {return $r->attributes->get('actor')->org_id ?? Api::fail('forbidden',403);}
 public static function actor(Request $r):object {return $r->attributes->get('actor');}
 public static function scoped(Request $r,string $table){return DB::table($table)->where('org_id',self::org($r));}
 public static function get(Request $r,string $table,string $id):object {return self::scoped($r,$table)->where('id',$id)->first() ?? Api::fail('not_found',404);}
 public static function page($query){return $query->orderBy('created_at','desc')->orderBy('id')->paginate(50);}
 public static function digest(string $secret):string {$key=config('flow.hmac_key'); if(!is_string($key)||strlen($key)<32) Api::fail('configuration',503); return hash_hmac('sha256',$secret,$key);}
 public static function secret():string {return bin2hex(random_bytes(24));}
 public static function audit(Request $r,string $action,string $entity,?string $id=null):void {
  $a=self::actor($r); self::add('audit_logs',['org_id'=>$a->org_id??null,'actor_id'=>$a->id??null,'action'=>$action,'entity'=>$entity,'entity_id'=>$id]);
 }
 public static function identity(?string $email):?string {
  if(!$email)return null; $email=strtolower(trim($email));$id=(string)Str::uuid();
  DB::table('identities')->insertOrIgnore(['id'=>$id,'email'=>$email,'created_at'=>now(),'updated_at'=>now()]);
  return DB::table('identities')->where('email',$email)->value('id');
 }
 public static function notify(string $org,string $account,string $key):void {
  if(DB::table('organizations')->where('id',$org)->value('notifications_enabled'))self::add('notifications',['org_id'=>$org,'account_id'=>$account,'key'=>$key]);
 }
 public static function event(?string $org,string $name,?string $member=null):void {
  self::add('product_events',['org_id'=>$org,'event_name'=>$name,'subject_hash'=>$member?self::digest($member):null]);
 }
}
