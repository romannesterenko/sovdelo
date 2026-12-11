<?php
namespace App\Http\Controllers\Api;
use App\Models\User;
use App\Services\Crm\Access;
use App\Services\Crm\MarketplaceImport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class MarketplaceController {
 private function owner(Request $r): User {
  $token=$r->bearerToken(); abort_unless(is_string($token)&&preg_match('/^smp_[a-f0-9]{64}$/D',$token),401);
  $row=DB::table('crm_marketplace_tokens')->where('token_hash',hash('sha256',$token))->where('expires_at','>',now())->first();
  abort_unless($row,401); $u=User::find($row->user_id); abort_unless($u&&(int)$u->auth_version===(int)$row->auth_version,401);
  $a=app(Access::class); abort_unless($a->enabled($u)&&$a->settings($u)['marketplace_enabled'],403); return $u;
 }
 private function reply(array $data,int $status=200) {return response()->json($data,$status)->header('Cache-Control','no-store');}
 public function me(Request $r) { $u=$this->owner($r); return $this->reply(['id'=>$u->id,'name'=>$u->name]); }
 public function settings(Request $r) { $s=app(Access::class)->settings($this->owner($r)); return $this->reply(['commission'=>$s['marketplace_commission'],'round_step'=>$s['marketplace_round_step'],'currency'=>'RUB']); }
 private function phone($v): string { $p=preg_replace('/[^0-9]/','',(string)$v); return strlen($p)===11&&$p[0]==='8'?'7'.substr($p,1):$p; }
 private function clientsQuery(User $u) {return DB::table('crm_clients')->where('user_id',$u->id)->select('id','name','phone','extra_phone','archived_at');}
 public function clients(Request $r) {
  $u=$this->owner($r); $q=trim($r->validate(['q'=>'nullable|string|max:160'])['q']??''); $p=$this->phone($q); $out=[];
  foreach($this->clientsQuery($u)->whereNull('archived_at')->orderBy('name')->orderBy('id')->cursor() as $c) {
   if($q===''||mb_stripos($c->name,$q)!==false||($p!==''&&(str_contains($this->phone($c->phone),$p)||str_contains($this->phone($c->extra_phone),$p)))) {$out[]=['id'=>$c->id,'name'=>$c->name,'phone'=>$c->phone]; if(count($out)>=30)break;}
  } return $this->reply(['clients'=>$out]);
 }
 public function createClient(Request $r) {
  $u=$this->owner($r); $d=$r->validate(['name'=>'required|string|max:160','phone'=>'nullable|string|max:80']); $d['name']=trim($d['name']); abort_if($d['name']==='',422,'Invalid name'); $p=$this->phone($d['phone']??null); abort_unless($p===''||(strlen($p)>=10&&strlen($p)<=15),422,'Invalid phone');
  return DB::transaction(function()use($u,$d,$p){
   User::whereKey($u->id)->lockForUpdate()->firstOrFail(); $matches=[];
   if($p!=='') foreach($this->clientsQuery($u)->cursor() as $c) if(in_array($p,[$this->phone($c->phone),$this->phone($c->extra_phone)],true))$matches[]=$c;
   abort_if(count($matches)>1||(count($matches)===1&&$matches[0]->archived_at),409,'Client requires manual review');
   if($matches)return $this->reply(['id'=>$matches[0]->id,'existing'=>true]);
   $id=DB::table('crm_clients')->insertGetId(['user_id'=>$u->id,'name'=>$d['name'],'phone'=>$p===''?null:'+'.$p,'type'=>'person','created_at'=>now(),'updated_at'=>now()]);
   DB::table('crm_audit_events')->insert(['user_id'=>$u->id,'event'=>'client.created','details'=>json_encode(['client_id'=>$id,'source'=>'marketplace_extension']),'created_at'=>now()]);
   return $this->reply(['id'=>$id,'existing'=>false],201);
  });
 }
 public function order(Request $r,MarketplaceImport $import) { $id=$import->create($this->owner($r),$r->all()); foreach(DB::table('crm_marketplace_order_items')->where('order_id',$id)->whereNotNull('image_url')->whereNull('image_path')->pluck('id') as $itemId) { \App\Jobs\MarketplacePhoto::dispatch((int)$itemId); } return $this->reply(['id'=>$id]); }
}
