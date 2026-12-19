<?php
namespace App\Support;
class Api {
 public static function ok(mixed $data=null,string $key='ok',int $status=200){return response()->json(['success'=>true,'message'=>__('messages.'.$key),'data'=>$data],$status);}
 public static function error(string $key,int $status,array $fields=[]){return response()->json(['success'=>false,'error'=>['code'=>strtoupper($key),'message'=>__('errors.'.$key),'fields'=>$fields]],$status);}
 public static function fail(string $key,int $status=422):never {throw new FlowException($key,$status);}
}
