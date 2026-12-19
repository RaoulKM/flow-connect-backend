<?php
namespace App\Http\Controllers\PublicSite;
use App\Support\{Api,Store};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class PublicController {
 public function plans(){return Api::ok(DB::table('plans')->where('active',true)->get());}
 public function contact(Request $r){$v=$r->validate(['name'=>'required|string|max:100','email'=>'required|email','message'=>'required|string|max:2000']);Store::add('contact_requests',$v);return Api::ok(null,'created',201);}
 public function ticket(Request $r){$v=$r->validate(['subject'=>'required|string|max:150','message'=>'required|string|max:2000']);$id=Store::add('support_tickets',['org_id'=>Store::org($r),'account_id'=>Store::actor($r)->id]+$v);return Api::ok(['id'=>$id],'created',201);}
}
